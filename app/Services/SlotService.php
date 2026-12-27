<?php

namespace App\Services;

use App\Mail\SlotHeld;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\StaffUser;
use App\Models\Training;
use App\Support\SupervisoryRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The waiting list of a full training, and the slots held for people.
 *
 * Slots come back in many ways: a withdrawal, a deletion, a transfer, HRD
 * adding some, the old OTRS. So nothing here listens for them. moveLater()
 * looks, at most once a minute, when somebody opens a page: the server runs
 * no scheduled jobs.
 *
 * Everything locks the training first, then the requests.
 */
class SlotService
{
    public const OFFER_HOURS = 24;

    public const GROUP_DAYS = 3;

    /** For each account and training. */
    public const GROUP_LIMIT = 20;

    /** Each one is an email, and the server runs no queue. The rest follow a minute later. */
    private const OFFERS_AT_ONCE = 20;

    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly SupervisoryService $supervisory,
    ) {}

    /** After the response, so nobody waits for it. */
    public static function moveLater(): void
    {
        defer(function (): void {
            try {
                if (Cache::add('slot-requests-moved', true, 60)) {
                    app(self::class)->move();
                }
            } catch (Throwable $e) {
                Log::error('[slots] waiting lists not moved', ['error' => $e->getMessage()]);
            }
        }, 'slot-requests');
    }

    /** Takes back what was not used in time, and offers what is free to whoever is next. */
    public function move(): void
    {
        SlotRequest::query()
            ->where('status', SlotRequest::WAITING)
            ->orWhere(fn ($query) => $query->where('status', SlotRequest::OFFERED)->where('expires_at', '<=', now()))
            ->distinct()->pluck('training_id')
            ->each(fn (int $id) => $this->moveTraining($id));
    }

    public function moveTraining(int $trainingId): void
    {
        $offered = DB::transaction(function () use ($trainingId): array {
            $training = Training::query()->lockForUpdate()->find($trainingId);
            $requests = SlotRequest::query()->where('training_id', $trainingId);

            $ended = (clone $requests)->where('status', SlotRequest::OFFERED)->where('expires_at', '<=', now())
                ->update(['status' => SlotRequest::ENDED]);

            if ($ended > 0) {
                $this->giveBack($trainingId, $ended);
            }

            if ($training === null || $this->begun($training)) {
                (clone $requests)->where('status', SlotRequest::WAITING)->update(['status' => SlotRequest::ENDED]);

                return [];
            }

            if (! $training->isPublished() || $training->registrationClosed()) {
                return [];
            }

            $free = min(self::OFFERS_AT_ONCE, (int) $training->refresh()->slots);
            $offered = [];

            foreach (SlotRequest::query()->queue($trainingId)->lockForUpdate()->get() as $request) {
                if (count($offered) >= $free) {
                    break;
                }

                // HRD may have added them by hand since.
                if ($this->registrations->has($training, ParticipantProfile::valuesFor($request->email))) {
                    $request->update(['status' => SlotRequest::REGISTERED]);

                    continue;
                }

                $request->update([
                    'status'     => SlotRequest::OFFERED,
                    'expires_at' => $this->endsBy($training, now()->addHours(self::OFFER_HOURS)->toImmutable()),
                ]);
                $offered[] = $request;
            }

            $this->take($trainingId, count($offered));

            return $offered;
        });

        foreach ($offered as $request) {
            SlotHeld::notify($request);
        }
    }

    /** Joining again after leaving puts them at the back. */
    public function join(Training $training, string $email): SlotRequest
    {
        $person = ParticipantProfile::valuesFor($email);

        return DB::transaction(function () use ($training, $email, $person): SlotRequest {
            $training = Training::query()->published()->lockForUpdate()->find($training->id);

            if ($training === null || $training->registrationClosed() || $this->begun($training)) {
                $this->refuse('This training is not open for registration.');
            }

            $request = SlotRequest::query()->where('training_id', $training->id)->where('email', $email)->first();

            if ($request?->status === SlotRequest::WAITING || $request?->isHeld()) {
                return $request;
            }

            if ($this->registrations->has($training, $person)) {
                $this->refuse('You are already on the list of participants for this training. If you withdrew and want to join again, please contact us.');
            }

            if ($this->supervisory->covers($training) && SupervisoryRule::refuses((string) ($person['salary_grade'] ?? ''))) {
                $this->refuse('This course is for Salary Grade ' . SupervisoryRule::minimum() . ' and above.');
            }

            if ((int) $training->slots > 0 && ! SlotRequest::query()->queue($training->id)->exists()) {
                $this->refuse('A slot has just opened. You can register now.');
            }

            // Their time ran out and nobody has looked since.
            if ($request?->status === SlotRequest::OFFERED) {
                $this->giveBack($training->id);
            }

            return SlotRequest::query()->updateOrCreate(['training_id' => $training->id, 'email' => $email], [
                'name'       => trim(($person['fname'] ?? '') . ' ' . ($person['lname'] ?? '')),
                'status'     => SlotRequest::WAITING,
                'queued_at'  => now(),
                'expires_at' => null,
                'invited_by' => null,
            ]);
        });
    }

    /** What a visitor may still take: nothing while others wait their turn. */
    public function freeFor(Training $training): int
    {
        return ! $training->isPublished() || $training->registrationClosed() || $this->begun($training)
            || SlotRequest::query()->queue($training->id)->exists() ? 0 : max(0, (int) $training->slots);
    }

    /**
     * Holds a slot for each of these people, all or none, and emails them.
     *
     * @param  array<int, array{fname: string, lname: string, email: string}>  $people
     */
    public function reserve(Training $training, string $by, array $people): int
    {
        $inviter = ParticipantProfile::valuesFor($by);

        $reserved = DB::transaction(function () use ($training, $by, $people, $inviter): array {
            $training = Training::query()->lockForUpdate()->findOrFail($training->id);
            $free = $this->freeFor($training);

            if ($free < count($people)) {
                throw ValidationException::withMessages(['people' => $free === 0
                    ? 'This training has no free slots right now.'
                    : "Only {$free} " . ($free === 1 ? 'slot is' : 'slots are') . ' left. Take some people off the list.']);
            }

            $before = SlotRequest::query()->where('training_id', $training->id)->lockForUpdate()->get()->keyBy('email');
            $used = $before->where('invited_by', $by)->whereIn('status', [SlotRequest::OFFERED, SlotRequest::REGISTERED])->count();

            if ($used + count($people) > self::GROUP_LIMIT) {
                throw ValidationException::withMessages(['people' => 'You can reserve up to ' . self::GROUP_LIMIT . " slots in one training, and you already have {$used}."]);
            }

            // The same words for each reason: who is registered is not this account's to know.
            $taken = array_filter($people, fn (array $person): bool => $before->get($person['email'])?->status === SlotRequest::OFFERED
                || $this->registrations->has($training, $person));

            if ($taken !== []) {
                throw ValidationException::withMessages(array_fill_keys(
                    array_map(fn (int $row): string => "people.{$row}.email", array_keys($taken)),
                    'We cannot reserve a slot for this person. They may already have one.',
                ));
            }

            $this->take($training->id, count($people));
            // Not past the closing date either: that is when HRD counts who is coming.
            $close = $training->deadline === null || $training->acceptsLateRegistration() ? null
                : CarbonImmutable::parse($training->deadline->toDateString(), 'Asia/Manila')->endOfDay()->utc();
            $until = $this->endsBy($training, now()->addDays(self::GROUP_DAYS)->toImmutable());

            return array_map(fn (array $person): SlotRequest => SlotRequest::query()->updateOrCreate(
                ['training_id' => $training->id, 'email' => $person['email']],
                [
                    'name'           => $person['fname'] . ' ' . $person['lname'],
                    'status'         => SlotRequest::OFFERED,
                    'queued_at'      => now(),
                    'expires_at'     => $close !== null && $close->isBefore($until) ? $close : $until,
                    'invited_by'     => $by,
                    'inviter_name'   => trim(($inviter['fname'] ?? '') . ' ' . ($inviter['lname'] ?? '')),
                    'inviter_agency' => $inviter['agency_name'] ?? null,
                ],
            ), $people);
        });

        // After the response: twenty emails take a while.
        defer(fn () => array_walk($reserved, fn (SlotRequest $request) => SlotHeld::notify($request)));

        return count($reserved);
    }

    /**
     * The slot held for this person, or null. Call it inside the transaction
     * that registers them: it locks the training, so the slot cannot run out meanwhile.
     */
    public function claim(int $trainingId, string $email): ?SlotRequest
    {
        Training::query()->lockForUpdate()->find($trainingId);
        $request = SlotRequest::query()->where('training_id', $trainingId)->where('email', $email)->lockForUpdate()->first();

        return $request?->isHeld() ? $request : null;
    }

    /** Off the waiting list, or giving up a held slot. The next person is asked at once. */
    public function leave(SlotRequest $request, ?StaffUser $actor = null): void
    {
        $left = DB::transaction(function () use ($request): bool {
            Training::query()->lockForUpdate()->find($request->training_id);
            $locked = SlotRequest::query()->open()->lockForUpdate()->find($request->id);

            if ($locked === null) {
                return false;
            }

            if ($locked->status === SlotRequest::OFFERED) {
                $this->giveBack($locked->training_id);
            }

            return $locked->update(['status' => SlotRequest::LEFT]);
        });

        if (! $left) {
            return;
        }

        if ($actor !== null) {
            AuditLog::record('SLOT_REQUEST_REMOVED', 'training', $request->training_id,
                detail: "Removed {$request->name} from the waitlist or held slots of " . $request->training?->name);
        }

        defer(fn () => rescue(fn () => $this->moveTraining($request->training_id)));
    }

    private function begun(Training $training): bool
    {
        return $training->start_date !== null && $training->start_date->toDateString() <= now('Asia/Manila')->toDateString();
    }

    /** Never held past the start of the training. */
    private function endsBy(Training $training, CarbonImmutable $time): CarbonImmutable
    {
        $start = $training->start_date === null ? null : CarbonImmutable::parse($training->start_date->toDateString(), 'Asia/Manila')->utc();

        return $start !== null && $start->isBefore($time) ? $start : $time;
    }

    private function take(int $trainingId, int $count): void
    {
        if ($count > 0) {
            Training::query()->whereKey($trainingId)->decrement('slots', $count);
        }
    }

    private function giveBack(int $trainingId, int $count = 1): void
    {
        Training::query()->whereKey($trainingId)->whereNotNull('slots')->increment('slots', $count);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['waitlist' => $why]);
    }
}
