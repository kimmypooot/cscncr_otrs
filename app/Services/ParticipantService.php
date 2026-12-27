<?php

namespace App\Services;

use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use App\Models\WithdrawalRequest;
use App\Support\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The write path for participant records.
 *
 * Every mutation staff can perform on a registration goes through here, for
 * three reasons that the legacy endpoints learned one at a time:
 *
 *  1. AUTHORISATION IS PER-RECORD, not per-page. A field-office account that
 *     may open the participants page may still not touch a participant from
 *     another office. The legacy app calls this the "cross-office IDOR guard"
 *     and repeats it in each endpoint; here it is assertCanManage(), called by
 *     every method below.
 *
 *  2. EVERY CHANGE IS AUDITED. Payment status in particular is the most
 *     fraud-sensitive field in the application — it decides whether someone is
 *     recorded as having paid — so it is logged with a real before/after, and
 *     deletion is logged with a full pre-delete snapshot, because the entry has
 *     to outlive its subject.
 *
 *  3. SLOT ACCOUNTING MUST BALANCE. Transferring between programmes moves a
 *     seat, so one programme's count has to go down as the other's goes up, in
 *     one transaction, or the catalogue starts lying about availability.
 */
class ParticipantService
{
    /** Corrected on every registration of a person, finished trainings included. */
    public const CORRECTIONS = ['fname', 'mname', 'lname', 'email', 'mobileno'];

    /** The rest is a record of its time: a finished training keeps what it has. */
    public const PERSONAL = [
        ...self::CORRECTIONS,
        'age', 'gender', 'civilstatus', 'positiontitle', 'position_level', 'employment_status', 'sector',
        'agency_name', 'agency_unit', 'agency_address', 'home_address', 'food_restrictions',
    ];

    /**
     * May this account act on this participant?
     *
     * HRD may act on any; a field office only on its own. This mirrors the
     * legacy check exactly, including that it is decided by the participant's
     * CURRENT location — so a transfer that changes it also changes who may
     * act next.
     */
    public function canManage(?StaffUser $user, Participant $participant): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isHrdAdmin()) {
            return true;
        }

        return Office::normalize($user->type) === $participant->officeCode();
    }

    public function assertCanManage(?StaffUser $user, Participant $participant): void
    {
        abort_unless($this->canManage($user, $participant), 403);
    }

    /**
     * Update a participant's own details.
     *
     * @param  array<string,mixed>  $attributes  Already validated and allowlisted.
     */
    public function update(Participant $participant, array $attributes, StaffUser $actor): Participant
    {
        $this->assertCanManage($actor, $participant);

        $before = $participant->only(array_keys($attributes));

        // An office may not hand its own participant to another office by
        // editing the location field — that would move the record outside its
        // own reach and, for a field office, outside anyone's but HRD's.
        // Reassignment is a transfer, and HRD's to make.
        if (array_key_exists('location', $attributes) && ! $actor->isHrdAdmin()) {
            unset($attributes['location']);
        }

        $participant->forceFill($attributes)->save();

        AuditLog::recordChange(
            'PARTICIPANT_UPDATED',
            'participant',
            $participant->id,
            $before,
            $participant->only(array_keys($attributes)),
            'Updated ' . $participant->fullName(),
        );

        return $participant->refresh();
    }

    /**
     * Everything registered under this person's full name AND email address.
     *
     * The name alone is not a person: namesakes share it. Without an address
     * nothing tells them apart, so that registration stands on its own.
     *
     * @return Builder<Participant>
     */
    public function registrationsOf(Participant $participant): Builder
    {
        $email = mb_strtolower(trim((string) $participant->email));

        return $email === ''
            ? Participant::query()->whereKey($participant->id)
            : Participant::query()->registeredWith($email)->where($participant->only(ParticipantProfile::NAMES));
    }

    /**
     * Correct a person on all their registrations at once.
     *
     * Only what differs from the registration the form was filled from is
     * written, so details that vary between trainings are left alone.
     *
     * @param  array<string,mixed>  $attributes  Already validated and allowlisted.
     * @return int How many registrations changed.
     */
    public function updatePerson(Participant $participant, array $attributes, StaffUser $actor): int
    {
        abort_unless($actor->isHrdAdmin(), 403);

        $changes = array_filter(
            array_intersect_key($attributes, array_flip(self::PERSONAL)),
            fn (mixed $value, string $key): bool => (string) $value !== (string) $participant->{$key},
            ARRAY_FILTER_USE_BOTH,
        );

        $before = [];
        $changed = DB::transaction(function () use ($participant, $changes, &$before): array {
            $changed = [];

            foreach ($this->registrationsOf($participant)->lockForUpdate()->get() as $registration) {
                $own = $this->isOver($registration) ? array_intersect_key($changes, array_flip(self::CORRECTIONS)) : $changes;

                if ($own !== []) {
                    $before[$registration->id] = $registration->only(array_keys($own));
                    $registration->forceFill($own)->save();
                    $changed[] = $registration;
                }
            }

            return $changed;
        });

        // After the commit: an audit entry outlives a rollback.
        foreach ($changed as $registration) {
            AuditLog::recordChange(
                'PARTICIPANT_UPDATED',
                'participant',
                $registration->id,
                $before[$registration->id],
                $registration->only(array_keys($before[$registration->id])),
                'Updated ' . $registration->fullName(),
            );
        }

        return count($changed);
    }

    /**
     * Record a payment decision.
     *
     * Kept separate from update() because it is the action that most needs to
     * be searchable in the audit trail on its own: PAYMENT_STATUS_CHANGED is
     * the verb an auditor looks for.
     */
    public function recordPayment(
        Participant $participant,
        string $status,
        ?string $orNumber,
        ?string $orDate,
        ?string $collectingOfficer,
        StaffUser $actor,
        bool $notify = true,
    ): Participant {
        $this->assertCanManage($actor, $participant);

        if (! in_array($status, Participant::PAYMENT_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'That is not a payment status.',
            ]);
        }

        $changes = [
            'status'             => $status,
            'orno'               => (string) $orNumber,
            'ordate'             => (string) $orDate,
            'collecting_officer' => (string) $collectingOfficer,
        ];

        $before = DB::transaction(function () use ($participant, $changes): array {
            $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);

            if (in_array($changes['status'], Participant::HOLDS_SLOT, true) && WithdrawalRequest::slotReturned($locked->id)) {
                $this->takeSlotAgain($locked);
            }

            $before = $locked->only(array_keys($changes));
            $locked->forceFill($changes)->save();

            return $before;
        });

        AuditLog::recordChange(
            'PAYMENT_STATUS_CHANGED',
            'participant',
            $participant->id,
            $before,
            $changes,
            'Payment record updated for ' . $participant->fullName(),
        );

        $participant->refresh();

        if ($notify && $before['status'] !== $status && ! $this->isOver($participant)) {
            $status === Participant::STATUS_PAID
                ? ParticipantUpdate::sendLater($participant, ParticipantUpdate::PAID)
                : ParticipantNotification::tell($participant->id, ParticipantNotification::REGISTRATION, (string) $participant->training, match ($status) {
                    Participant::STATUS_PENDING         => 'Your payment is not confirmed yet. My Trainings shows what to do next.',
                    Participant::STATUS_PROMISSORY_NOTE => 'You may attend with a promissory note. Please send your receipt once you have paid.',
                    Participant::STATUS_CANCELLED       => 'Your registration is cancelled. If you did not expect this, please contact us.',
                    default                             => "Your registration is now marked: {$status}. If you have questions, please contact us.",
                });
        }

        return $participant;
    }

    /** Old records get corrected too, and that must not write to anybody. */
    public function isOver(Participant $participant): bool
    {
        $end = $participant->training_end_date?->toDateString();

        return $end !== null && $end < now('Asia/Manila')->toDateString();
    }

    /** Someone whose withdrawal gave the slot back is taking part after all. */
    private function takeSlotAgain(Participant $participant): void
    {
        $training = Training::query()->lockForUpdate()->find($this->trainingOf($participant)?->id);

        if ($training?->slots !== null) {
            if ($training->slots <= 0) {
                throw ValidationException::withMessages([
                    'status' => 'This person withdrew and the training has no slots left. Add a slot first.',
                ]);
            }

            $training->decrement('slots');
        }

        $participant->withdrawals()->update(['slot_returned' => false]);
    }

    /** Mark attendance as completed, or walk it back. */
    public function setTrainingStatus(Participant $participant, string $status, StaffUser $actor): Participant
    {
        $this->assertCanManage($actor, $participant);

        if (! in_array($status, Participant::TRAINING_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status_training' => 'That is not a training status.',
            ]);
        }

        $before = ['status_training' => $participant->status_training];

        $participant->forceFill(['status_training' => $status])->save();

        AuditLog::recordChange(
            'TRAINING_STATUS_CHANGED',
            'participant',
            $participant->id,
            $before,
            ['status_training' => $status],
            $participant->fullName() . ' marked ' . $status,
        );

        if ($before['status_training'] !== $status) {
            ParticipantNotification::tell($participant->id, ParticipantNotification::RECORD, (string) $participant->training, self::markedAs($status));
        }

        return $participant->refresh();
    }

    /**
     * Mark many participants at once. HRD only, as in the legacy.
     *
     * One audit entry for the batch, holding who had which status before: a
     * training can have 3,000 people.
     *
     * @param  Builder<Participant>  $selection
     */
    public function setTrainingStatuses(Builder $selection, string $status, Training $training, StaffUser $actor): int
    {
        abort_unless($actor->isHrdAdmin(), 403);

        return $this->changeAll(
            $selection->where('status_training', '!=', $status),
            ['status_training' => $status],
            fn (Participant $p): string => (string) $p->status_training,
            'PARTICIPANTS_STATUS_CHANGED',
            'marked ' . $status,
            $training,
            ParticipantNotification::RECORD,
            self::markedAs($status),
        );
    }

    private static function markedAs(string $status): string
    {
        return "You are now marked: {$status}.";
    }

    /**
     * Change the dates stored on registrations, not on the training. HRD only.
     *
     * @param  Builder<Participant>  $selection
     * @return array{int, string} How many, and the dates as stored.
     */
    public function reschedule(Builder $selection, string $start, string $end, Training $training, StaffUser $actor): array
    {
        abort_unless($actor->isHrdAdmin(), 403);

        // Taking another run's dates would move people into it without their slots.
        $anotherRun = Training::query()
            ->where('name', $training->name)
            ->whereKeyNot($training->id)
            ->whereDate('start_date', $start)
            ->whereDate('end_date', $end)
            ->exists();

        if ($anotherRun) {
            throw ValidationException::withMessages([
                'start_date' => 'This course already has a schedule on those dates. Use Transfer Training instead, so the slots are updated.',
            ]);
        }

        $dates = RegistrationService::formatTrainingDate($start, $end);

        $count = $this->changeAll(
            $selection,
            ['training_start_date' => $start, 'training_end_date' => $end, 'date_training' => $dates],
            fn (Participant $p): string => $p->training_start_date?->toDateString() . ' to ' . $p->training_end_date?->toDateString(),
            'PARTICIPANTS_RESCHEDULED',
            'rescheduled to ' . $dates,
            $training,
            'New training dates',
            // A correction of an old record is news to nobody.
            $end < now('Asia/Manila')->toDateString() ? null : "Your training is now on {$dates}.",
        );

        return [$count, $dates];
    }

    /**
     * @param  Builder<Participant>  $selection
     * @param  array<string, string>  $changes
     * @param  callable(Participant): string  $previous
     */
    private function changeAll(Builder $selection, array $changes, callable $previous, string $action, string $what, Training $training, string $title, ?string $text): int
    {
        $before = DB::transaction(function () use ($selection, $changes, $previous): array {
            $rows = $selection->lockForUpdate()->get(['id', ...array_keys($changes)]);
            Participant::query()->whereKey($rows->modelKeys())->update($changes);

            return $rows->groupBy($previous)->map->modelKeys()->all();
        });

        $count = array_sum(array_map(count(...), $before));

        if ($count > 0) {
            AuditLog::record($action, 'training', $training->id, before: $before, after: $changes,
                detail: $count . ' participant(s) ' . $what . ' — ' . $training->name);

            if ($text !== null) {
                ParticipantNotification::tell(array_merge(...array_values($before)), $title, $training->name, $text);
            }
        }

        return $count;
    }

    /** The run this person registered for, or null when that is not certain. */
    public function trainingOf(Participant $participant): ?Training
    {
        $start = substr((string) $participant->getRawOriginal('training_start_date'), 0, 10);
        $end = substr((string) $participant->getRawOriginal('training_end_date'), 0, 10);
        $runs = Training::query()->where('name', $participant->training)->get();

        return $runs->first(
            fn (Training $t) => $t->start_date?->toDateString() === $start && $t->end_date?->toDateString() === $end,
            // Rescheduled since: still certain when the course ran only once.
            $runs->count() === 1 ? $runs->first() : null,
        );
    }

    /** Detaches the proof of payment. The file stays in storage, with its path in the audit entry. */
    public function deleteProof(Participant $participant, string $reason, StaffUser $actor): void
    {
        $this->assertCanManage($actor, $participant);

        $before = (string) $participant->proof_file;
        abort_if($before === '', 404, 'No file attached.');

        $participant->forceFill(['proof_file' => ''])->save();

        AuditLog::record(
            'PROOF_OF_PAYMENT_DELETED',
            'participant',
            $participant->id,
            before: ['proof_file' => $before],
            after: ['proof_file' => '', 'reason' => $reason],
            detail: 'Proof of payment deleted for ' . $participant->fullName(),
        );

        // Somebody already Paid has nothing to send again.
        if (in_array($participant->status, [Participant::STATUS_PENDING, Participant::STATUS_PROMISSORY_NOTE], true) && ! $this->isOver($participant)) {
            ParticipantUpdate::sendLater($participant, ParticipantUpdate::RECEIPT_REFUSED, $reason);
        }
    }

    /**
     * Delete a registration.
     *
     * The snapshot is taken BEFORE the delete and logged with it: "participant
     * 4821 was deleted" is worth very little without what the row contained,
     * and there is nothing left to join to afterwards.
     *
     * Uploaded files are deliberately NOT deleted. A proof-of-payment scan is
     * evidence of a transaction; if the registration was removed in error, the
     * bytes are the only way back. Removing them is a separate, explicit act.
     */
    public function delete(Participant $participant, StaffUser $actor): void
    {
        $this->assertCanManage($actor, $participant);

        $snapshot = $participant->getAttributes();
        $id = $participant->id;
        $name = $participant->fullName();
        $training = $participant->training;
        $status = $participant->status;
        $files = $participant->uploadedFiles();
        $document = app(SupervisoryService::class)->documentOf($participant);

        if ($document !== null) {
            $snapshot['supervisory_document'] = $files['Supervisory document'] = $document;
        }

        $run = $this->trainingOf($participant);

        DB::transaction(function () use ($participant, $run): void {
            Participant::query()->lockForUpdate()->find($participant->id);
            $returned = WithdrawalRequest::slotReturned($participant->id);
            $participant->delete();
            ParticipantNotification::query()->where('participant_id', $participant->id)->delete();

            if ($returned) {
                return;
            }

            // Return the seat to that run only: other runs share the name.
            Training::query()
                ->whereKey($run?->id)
                ->whereNotNull('slots')
                ->increment('slots');
        });

        AuditLog::record(
            'PARTICIPANT_DELETED',
            'participant',
            $id,
            before: $snapshot,
            detail: $name . ' — ' . ($training ?: 'unknown training')
                . ' (status: ' . ($status ?: 'unknown') . ')'
                . ($files !== [] ? ' — ' . count($files) . ' uploaded file(s) retained' : ''),
        );
    }

    /**
     * Move registrations to another programme.
     *
     * Transfers are HRD-only: a field office moving someone into another
     * office's programme would be writing outside its own boundary.
     *
     * The programme's identity is read from the LOCKED row, never from the
     * request, and the seat count moves with the participant. Both halves are
     * in one transaction so a failure cannot leave a seat counted twice.
     *
     * @param  list<int>  $participantIds
     * @return int How many were moved.
     */
    public function transfer(array $participantIds, int $targetTrainingId, StaffUser $actor): int
    {
        abort_unless($actor->isHrdAdmin(), 403);

        if ($participantIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($participantIds, $targetTrainingId): int {
            $target = Training::query()->lockForUpdate()->find($targetTrainingId);

            if ($target === null) {
                throw new RuntimeException('That training no longer exists.');
            }

            $participants = Participant::query()
                ->whereIn('id', $participantIds)
                ->lockForUpdate()
                ->get();

            $moved = 0;
            $seats = 0;
            // By run, not name: moving someone between two runs of one course is a real transfer.
            $runOf = fn (Participant $p): string => Training::runKey(
                $p->training,
                $p->getRawOriginal('training_start_date'),
                $p->getRawOriginal('training_end_date'),
            );
            $targetRun = Training::runKey($target->name, $target->start_date?->toDateString(), $target->end_date?->toDateString());

            foreach ($participants as $participant) {
                if ($runOf($participant) === $targetRun) {
                    continue; // already there
                }

                // Somebody withdrawn holds no seat to move.
                $seated = ! WithdrawalRequest::slotReturned($participant->id);

                if ($seated && $target->slots !== null && $target->slots - $seats <= 0) {
                    throw ValidationException::withMessages([
                        'newTrainingId' => 'That training has no remaining slots.',
                    ]);
                }

                $before = $participant->only([
                    'training', 'date_training', 'training_start_date', 'training_end_date',
                ]);

                $origin = $participant->training;
                $originRun = $this->trainingOf($participant);

                // Programme identity comes from the locked row, exactly as it
                // does at registration — never from the request body.
                // start_date/end_date are cast to dates; formatTrainingDate
                // takes the Y-m-d strings, matching how RegistrationService
                // calls it, so transferred rows read identically to registered
                // ones.
                $targetStart = $target->start_date?->toDateString();
                $targetEnd = $target->end_date?->toDateString();

                $participant->forceFill([
                    'training'            => $target->name,
                    'date_training'       => RegistrationService::formatTrainingDate($targetStart, $targetEnd),
                    'training_start_date' => $targetStart,
                    'training_end_date'   => $targetEnd,
                ])->save();

                if ($seated) {
                    // The seat moves: the origin gets one back, the target gives one up.
                    Training::query()->whereKey($originRun?->id)->whereNotNull('slots')->increment('slots');
                    Training::query()->whereKey($target->id)->whereNotNull('slots')
                        ->where('slots', '>', 0)->decrement('slots');
                    $seats++;
                }

                AuditLog::recordChange(
                    'PARTICIPANT_TRANSFERRED',
                    'participant',
                    $participant->id,
                    $before,
                    $participant->only([
                        'training', 'date_training', 'training_start_date', 'training_end_date',
                    ]),
                    $participant->fullName() . ': ' . ($origin ?: 'unknown') . ' → ' . $target->name,
                );

                if (! $this->isOver($participant)) {
                    ParticipantNotification::tell(
                        $participant->id,
                        'You were moved to another training',
                        $target->name,
                        'Before: ' . ($origin ?: 'no training') . ".\nNow: {$target->name}, {$participant->date_training}.",
                    );
                }

                $moved++;
            }

            return $moved;
        });
    }
}
