<?php

namespace App\Services;

use App\Models\EventPage;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\SlotRequest;
use App\Models\StaffUser;
use App\Models\Training;
use App\Support\LandingContent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The write path for training programmes.
 *
 * Port of the legacy admin/hrd/ trio — add_training.php, update_training.php
 * and delete_training.php — with their three sharpest edges handled explicitly
 * rather than inherited.
 *
 * ---------------------------------------------------------------------------
 * 1. PUBLISHING IS NOT A FORM FIELD
 * ---------------------------------------------------------------------------
 *
 * `trainings.status` is the publish gate: 'Active' means the programme appears
 * on the public catalogue and accepts registrations, and
 * Training::scopePublished() is the only thing standing between the table and
 * the public. The legacy app treated it as ordinary data — add_training.php
 * hard-coded 'Active' into its INSERT, and update_training.php took it straight
 * from a dropdown next to the deadline field. Here it is settable only by
 * publish()/unpublish(), each audited, and never present in a FormRequest.
 *
 * The legacy screen also ran, on every page view:
 *
 *     UPDATE trainings SET status = 'Inactive'
 *      WHERE deadline <= CURDATE() AND status = 'Active'
 *
 * That write-on-read is why all 90 rows are 'Inactive' today and the public
 * catalogue is empty. It is NOT ported — a GET must not change what the public
 * can see. publish() refuses an expired programme instead, and the list screen
 * shows the deadline state as a badge.
 *
 * ---------------------------------------------------------------------------
 * 2. THERE IS NO FOREIGN KEY TO REGISTRATIONS
 * ---------------------------------------------------------------------------
 *
 * `participants` has no training_id. It copies the programme's NAME and dates
 * at registration time, and every legacy query joins the two on that name
 * (Participant::scopeForTraining). Two consequences, both handled below:
 *
 *   - RENAMING a programme that has registrations would orphan every one of
 *     them. rename is therefore BLOCKED once the first registration exists.
 *   - DELETING one would leave its registrations pointing at a programme that
 *     no longer exists. Deletion is blocked while any remain — the legacy rule,
 *     kept — and additionally blocked while the programme is published.
 *
 * Changing the DATES of a programme with registrations is allowed, and does NOT
 * rewrite the dates already stored on those rows: 22,866 participant rows are
 * the historical record of what each person registered for, and a reschedule
 * must not silently restate it. The count of affected rows goes into the audit
 * entry so the divergence is on record, and the edit screen says so on its face.
 *
 * ---------------------------------------------------------------------------
 * 3. STRICT MODE AND LATIN1
 * ---------------------------------------------------------------------------
 *
 * Nine columns on `trainings` are NOT NULL with no DEFAULT (name, link,
 * location, fee, mode, target, level, slots, description, status). The legacy
 * INSERT gets MySQL's implicit '' for anything it omits; the same INSERT from
 * Laravel, which sets strict mode on its own session, fails outright. row()
 * below names every one of them. The table is also latin1_swedish_ci — folding
 * happens in TrainingRequest, before anything reaches here.
 */
class TrainingService
{
    /**
     * Programmes are not owned per-office the way participants are: there is no
     * tenant column on `trainings` and a programme belongs to the Learning and
     * Development catalogue as a whole. So the re-check is the role itself.
     *
     * The `hrd` middleware already enforces this on the routes. Repeating it
     * here is deliberate: the middleware protects the ROUTE, and a future caller
     * (a console command, a queued job, another controller) would not go through
     * it.
     */
    private function assertHrd(?StaffUser $actor): void
    {
        abort_unless($actor !== null && $actor->isHrdAdmin(), 403);
    }

    /**
     * Create a programme, UNPUBLISHED.
     *
     * @param  array<string,mixed>  $attributes  From TrainingRequest::trainingAttributes().
     */
    public function create(array $attributes, StaffUser $actor): Training
    {
        $this->assertHrd($actor);

        $training = Training::query()->forceCreate($this->row($attributes));

        AuditLog::record(
            'TRAINING_CREATED',
            'training',
            $training->id,
            after: $this->auditable($training),
            detail: 'Created (unpublished): ' . $training->name,
        );

        return $training;
    }

    /**
     * Edit a programme.
     *
     * Does not touch `status`. An edit cannot publish or unpublish.
     *
     * @param  array<string,mixed>  $attributes  From TrainingRequest::trainingAttributes().
     *
     * @throws ValidationException When renaming a programme that has registrations.
     */
    public function update(Training $training, array $attributes, StaffUser $actor): Training
    {
        $this->assertHrd($actor);

        $registrations = $this->registrationCount($training);
        $renaming = $attributes['name'] !== $training->name;

        if ($renaming && $registrations > 0) {
            throw ValidationException::withMessages([
                'name' => sprintf(
                    'This training cannot be renamed: %d registration(s) are linked to it by name, '
                    . 'and renaming it would detach every one of them. Create a new training instead.',
                    $registrations,
                ),
            ]);
        }

        $before = $this->auditable($training);
        // Found by the dates they were taken under, which the save may change.
        $people = Participant::query()->forTraining($training)->whereNotIn('status', [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED])->pluck('id')->all();

        // Named columns only, and `status` is not among them.
        $training->forceFill($this->row($attributes, forCreate: false))->save();

        $datesChanged = $before['start_date'] !== $training->start_date?->toDateString()
            || $before['end_date'] !== $training->end_date?->toDateString();

        AuditLog::recordChange(
            'TRAINING_UPDATED',
            'training',
            $training->id,
            $before,
            $this->auditable($training),
            'Updated ' . $training->name
                // The one consequence an auditor cannot reconstruct later: the
                // registrations keep the dates they were taken under.
                . ($datesChanged && $registrations > 0
                    ? sprintf(' — dates changed; %d existing registration(s) keep their stored dates', $registrations)
                    : ''),
        );
        $this->tellOfChanges($before, $training, $people);

        return $training->refresh();
    }

    /**
     * Never the dates: registrations keep theirs until Reschedule, which tells people itself.
     *
     * @param  array<string, mixed>  $before
     * @param  array<int, int>  $people
     */
    private function tellOfChanges(array $before, Training $training, array $people): void
    {
        $end = $training->end_date?->toDateString();

        // Old trainings get corrected too, and that is news to nobody.
        if ($people === [] || ($end !== null && $end < now('Asia/Manila')->toDateString())) {
            return;
        }

        $now = $training->status_trng;
        $stopped = [Training::CYCLE_CANCELLED, Training::CYCLE_SCHEDULED];

        if ($now !== $before['status_trng'] && ($now === Training::CYCLE_CANCELLED || $now === Training::CYCLE_SCHEDULED)) {
            $now === Training::CYCLE_CANCELLED
                ? ParticipantNotification::tell($people, 'Training cancelled', $training->name, 'This training will not push through. Please contact us about a fee already paid.')
                : ParticipantNotification::tell($people, 'Training postponed', $training->name, 'We will announce the new dates.');

            return;
        }

        $news = array_keys(array_filter([
            'This training will push through.'  => in_array($before['status_trng'], $stopped, true) && ! in_array($now, $stopped, true),
            "Venue: {$training->location}"      => $training->location !== $before['location'],
            "Mode: {$training->mode}"           => $training->mode !== $before['mode'],
            'The link for joining has changed. My Trainings shows it once your place is confirmed.' => $training->joinLink() !== null && $training->link !== $before['link'],
        ]));

        if ($news !== []) {
            ParticipantNotification::tell($people, 'Training details changed', $training->name, implode("\n", $news));
        }
    }

    /**
     * Put a programme on the public catalogue.
     *
     * The one action in this module with an effect outside the office. Refused
     * unless the record is complete and its deadline is still ahead — see
     * Training::publishingBlockers().
     *
     * @throws ValidationException
     */
    public function publish(Training $training, StaffUser $actor): Training
    {
        $this->assertHrd($actor);

        if ($training->isPublished()) {
            throw ValidationException::withMessages([
                'status' => 'This training is already published.',
            ]);
        }

        $blockers = $training->publishingBlockers();

        if ($blockers !== []) {
            throw ValidationException::withMessages([
                'status' => 'This training cannot be published yet. ' . implode(' ', $blockers),
            ]);
        }

        $training->forceFill(['status' => Training::STATUS_PUBLISHED])->save();

        AuditLog::recordChange(
            'TRAINING_PUBLISHED',
            'training',
            $training->id,
            ['status' => Training::STATUS_UNPUBLISHED],
            ['status' => Training::STATUS_PUBLISHED],
            'Published to the public catalogue: ' . $training->name
                . ' (' . $training->slots . ' slots, registration closes '
                . ($training->deadline?->toDateString() ?? 'n/a')
                . ($training->allow_late_registration ? ', late registration allowed' : '') . ')',
        );

        return $training->refresh();
    }

    /**
     * Take a programme off the public catalogue.
     *
     * Reversible and deliberately unguarded by completeness checks — the way
     * back from a mistaken publish must never itself be blocked. Registrations
     * already taken are untouched; they remain visible to staff and the
     * participants keep their places.
     */
    public function unpublish(Training $training, StaffUser $actor): Training
    {
        $this->assertHrd($actor);

        if (! $training->isPublished()) {
            throw ValidationException::withMessages([
                'status' => 'This training is not currently published.',
            ]);
        }

        $registrations = $this->registrationCount($training);

        $training->forceFill(['status' => Training::STATUS_UNPUBLISHED])->save();

        AuditLog::recordChange(
            'TRAINING_UNPUBLISHED',
            'training',
            $training->id,
            ['status' => Training::STATUS_PUBLISHED],
            ['status' => Training::STATUS_UNPUBLISHED],
            'Withdrawn from the public catalogue: ' . $training->name
                . ' (' . $registrations . ' registration(s) retained)',
        );

        return $training->refresh();
    }

    /**
     * Delete a programme.
     *
     * Two guards, and neither is cosmetic:
     *
     *  - WITH REGISTRATIONS: refused. This is the legacy rule
     *    (delete_training.php counted `participants WHERE training = (SELECT
     *    name ...)` and bailed), and the reason is the missing foreign key — a
     *    deleted programme leaves its registrations pointing at nothing, with
     *    no way back to what they were for. The count is this run's own, plus any
     *    registration under its name whose dates match no run at all.
     *
     *  - WHILE PUBLISHED: refused, which the legacy app did not do. Deleting a
     *    live catalogue entry would withdraw it from the public in the same
     *    stroke as destroying it. Unpublishing first is one click, is audited
     *    on its own, and is reversible.
     *
     * There is no soft delete on this table, so the audit entry carries a full
     * pre-delete snapshot — it is all that will be left.
     *
     * @throws ValidationException
     */
    public function delete(Training $training, StaffUser $actor): void
    {
        $this->assertHrd($actor);

        if ($training->isPublished()) {
            throw ValidationException::withMessages([
                'status' => 'Unpublish this training before deleting it, so withdrawing it from the '
                    . 'public catalogue is a decision of its own.',
            ]);
        }

        $registrations = $this->registrationCount($training);

        if ($registrations > 0) {
            throw ValidationException::withMessages([
                'status' => sprintf(
                    'Cannot delete: %d registration(s) are linked to this training by name and would be '
                    . 'left pointing at nothing. Mark it Completed or Cancelled instead.',
                    $registrations,
                ),
            ]);
        }

        $snapshot = $training->getAttributes();
        $id = $training->id;
        $name = $training->name;

        $page = EventPage::of($training);

        DB::transaction(function () use ($training, $id, $page): void {
            $this->cancelPendingExclusiveInvitations($id);

            $page?->delete();
            SlotRequest::query()->where('training_id', $id)->delete();
            $training->delete();
        });

        if ($page?->poster !== null) {
            LandingContent::deletePhoto($page->poster);
        }

        AuditLog::record(
            'TRAINING_DELETED',
            'training',
            $id,
            before: $snapshot,
            detail: 'Deleted unpublished training with no registrations: ' . $name,
        );
    }

    /**
     * Housekeeping, not a security control.
     *
     * Carried over from delete_training.php: pending exclusive-registration
     * invitations are listed per training_id, so once the programme is gone
     * they are unreachable from any screen and would sit PENDING for ever. The
     * public redemption path re-validates that the programme exists and is
     * published on every use, so an uncancelled row could not have been
     * redeemed anyway.
     *
     * Guarded by hasTable because `exclusive_registrations` belongs to the
     * legacy app and has no model, migration or test fixture on this side.
     */
    private function cancelPendingExclusiveInvitations(int $trainingId): void
    {
        if (! Schema::hasTable('exclusive_registrations')) {
            return;
        }

        DB::table('exclusive_registrations')
            ->where('training_id', $trainingId)
            ->where('status', 'PENDING')
            ->update(['status' => 'CANCELLED']);
    }

    // ------------------------------------------------------- training status

    /**
     * Trainings whose status has fallen behind their dates and payments.
     *
     * - Registration closed, still "Ongoing Registration": "Accepting Payments".
     * - Ended, everyone settled: "Completed".
     *
     * Never "Completed" while anyone is Pending or on a promissory note: the
     * legacy proof-of-payment page lists only the two open statuses, so
     * completing a training stops its participants from uploading. Cancelled and
     * Scheduled Until Further Notice are decisions, so they are never suggested
     * or changed here.
     *
     * @return \Illuminate\Support\Collection<int, array{id:int, name:string, dateRange:string, current:string, suggested:string, outstanding:int}>
     */
    public function statusSuggestions(): \Illuminate\Support\Collection
    {
        $today = now('Asia/Manila')->toDateString();

        $runs = Participant::query()
            ->toBase()
            ->select('training', 'training_start_date', 'training_end_date')
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as outstanding',
                [Participant::STATUS_PENDING, Participant::STATUS_PROMISSORY_NOTE],
            )
            ->groupBy('training', 'training_start_date', 'training_end_date')
            ->get()
            ->keyBy(fn (object $r) => Training::runKey($r->training, $r->training_start_date, $r->training_end_date));

        return Training::query()
            ->whereIn('status_trng', [Training::CYCLE_ONGOING_REGISTRATION, Training::CYCLE_ACCEPTING_PAYMENTS])
            ->orderByDesc('start_date')
            ->get()
            ->map(function (Training $t) use ($runs, $today): array {
                $run = $runs->get(Training::runKey($t->name, $t->start_date?->toDateString(), $t->end_date?->toDateString()));
                // Nobody owes anything on a free training.
                $outstanding = $t->feeLabel() === 'Free' ? 0 : (int) ($run->outstanding ?? 0);
                $ended = $t->end_date !== null && $t->end_date->toDateString() < $today;

                return [
                    'id'          => $t->id,
                    'name'        => $t->name,
                    'dateRange'   => $t->dateRange(),
                    'current'     => $t->status_trng,
                    'suggested'   => match (true) {
                        // No matching registrations can mean a rescheduled training
                        // whose people are stored under the old dates, so it is not
                        // proof that everyone has settled.
                        $ended && $run !== null && $outstanding === 0 => Training::CYCLE_COMPLETED,
                        $ended || $t->registrationClosed() => Training::CYCLE_ACCEPTING_PAYMENTS,
                        default => $t->status_trng,
                    },
                    'outstanding' => $outstanding,
                ];
            })
            ->filter(fn (array $s): bool => $s['suggested'] !== $s['current'])
            ->values();
    }

    /**
     * Apply one suggested status to the trainings HRD was shown.
     *
     * Suggestions are worked out again here, so an id that no longer qualifies
     * (someone's payment was reopened meanwhile) is skipped, not forced.
     *
     * @param  list<int>  $ids
     */
    public function applySuggestedStatus(string $status, array $ids, StaffUser $actor): int
    {
        $this->assertHrd($actor);

        $changed = DB::transaction(function () use ($status, $ids) {
            Training::query()->whereKey($ids)->lockForUpdate()->get();

            return $this->statusSuggestions()
                ->where('suggested', $status)
                ->whereIn('id', $ids)
                ->each(fn (array $s) => Training::query()->whereKey($s['id'])->update(['status_trng' => $status]));
        });

        foreach ($changed as $s) {
            AuditLog::recordChange(
                'TRAINING_STATUS_CHANGED',
                'training',
                $s['id'],
                ['status_trng' => $s['current']],
                ['status_trng' => $status],
                'Suggested status applied: ' . $s['name'] . ' (' . $s['outstanding'] . ' with payment outstanding)',
            );
        }

        return $changed->count();
    }

    // ------------------------------------------------------------- counting

    /**
     * How many registrations one run of a training has.
     *
     * Through Participant::scopeForTraining, which the participant list also
     * uses, so the number shown always matches the list it links to.
     */
    public function registrationCount(Training $training): int
    {
        return Participant::query()->forTraining($training)->count();
    }

    /**
     * The same counts for the whole list of trainings, in one query, by id.
     *
     * Follows scopeForTraining's rule. It must be given every training: a run
     * left out would have its registrations treated as matching no run.
     *
     * @param  Collection<int,Training>  $trainings
     * @return array<int,array{total:int,paid:int}>
     */
    public function registrationCounts(Collection $trainings): array
    {
        $byRun = $trainings->groupBy(fn (Training $t) => Training::runKey(
            $t->name,
            $t->start_date?->toDateString(),
            $t->end_date?->toDateString(),
        ));
        $byName = $trainings->groupBy(fn (Training $t) => Training::runKey($t->name, null, null));

        $rows = Participant::query()
            ->toBase()
            ->select('training', 'training_start_date', 'training_end_date')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS paid',
                [Participant::STATUS_PAID],
            )
            ->groupBy('training', 'training_start_date', 'training_end_date')
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $runs = $byRun->get(Training::runKey($row->training, $row->training_start_date, $row->training_end_date))
                ?? $byName->get(Training::runKey($row->training, null, null), []);

            foreach ($runs as $training) {
                $counts[$training->id]['total'] = ($counts[$training->id]['total'] ?? 0) + (int) $row->total;
                $counts[$training->id]['paid'] = ($counts[$training->id]['paid'] ?? 0) + (int) $row->paid;
            }
        }

        return $counts;
    }

    // -------------------------------------------------------------- writing

    /**
     * The columns written, named one by one.
     *
     * Ten columns on this table are NOT NULL with no DEFAULT, so strict mode
     * rejects an INSERT that leaves any of them out. `status` is supplied here and
     * taken from no request: it starts UNPUBLISHED and only publish()/unpublish()
     * move it.
     *
     * @param  array<string,mixed>  $attributes
     * @return array<string,mixed>
     */
    private function row(array $attributes, bool $forCreate = true): array
    {
        $row = [
            'name'          => $attributes['name'],
            'location'      => $attributes['location'],
            'start_date'    => $attributes['start_date'],
            'end_date'      => $attributes['end_date'],
            'deadline'      => $attributes['deadline'],
            'mode'          => $attributes['mode'],
            'link'          => $attributes['link'],
            'fee'           => $attributes['fee'],
            'level'         => $attributes['level'],
            'slots'         => $attributes['slots'],
            'status_trng'   => $attributes['status_trng'],
            'special_event' => $attributes['special_event'],
            'allow_late_registration' => $attributes['allow_late_registration'],
            'target'        => $attributes['target'],
            'description'   => $attributes['description'],
        ];

        if (Training::availablePillars() !== []) {
            $row['pillar'] = $attributes['pillar'];
        }

        if ($forCreate) {
            $row['status'] = Training::STATUS_UNPUBLISHED;
        }

        return $row;
    }

    /**
     * The fields worth keeping in the audit trail.
     *
     * `description` and `target` are left out: they are long free text and
     * recordChange() only logs what differs, so including them would routinely
     * push a single-field edit past the entry's readable size for no forensic
     * gain. What changed about them is recoverable from the row itself.
     *
     * @return array<string,mixed>
     */
    private function auditable(Training $training): array
    {
        return [
            'name'          => $training->name,
            'location'      => $training->location,
            'start_date'    => $training->start_date?->toDateString(),
            'end_date'      => $training->end_date?->toDateString(),
            'deadline'      => $training->deadline?->toDateString(),
            'mode'          => $training->mode,
            'link'          => $training->link,
            'fee'           => $training->fee,
            'level'         => $training->level,
            'pillar'        => (string) $training->pillar,
            'slots'         => $training->slots,
            'status_trng'   => $training->status_trng,
            'special_event' => $training->special_event,
            'allow_late_registration' => (bool) $training->allow_late_registration,
            'status'        => $training->status,
        ];
    }
}
