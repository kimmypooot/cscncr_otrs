<?php

namespace App\Services;

use App\Mail\TrainingReminder;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Emails a training's participants the day before it starts. Staff press the button: the host has no scheduler. */
class ReminderService
{
    public const ACTION = 'TRAINING_REMINDER_SENT';

    /** shortcut: mail goes out during the request, so this many per press; use a queue if the host ever allows one. */
    public const PER_PRESS = 50;

    /** Consecutive failures that mean the mailbox is refusing, not one bad address. */
    private const GIVE_UP_AFTER = 3;

    /**
     * Trainings about to start, with people this account can remind and nobody has yet.
     *
     * @return Collection<int, covariant array{id:int, name:string, dates:string, waiting:int, reminded:int}>
     */
    public function due(StaffUser $actor): Collection
    {
        return $this->startingSoon()->orderBy('start_date')->orderBy('name')->get()
            ->map(function (Training $training) use ($actor): array {
                $everyone = $this->recipients($training, $actor)->pluck('id');
                $waiting = $everyone->diff($this->reminded($training))->count();

                return [
                    'id'       => $training->id,
                    'name'     => $training->name,
                    'dates'    => $training->dateRange(),
                    'waiting'  => $waiting,
                    'reminded' => $everyone->count() - $waiting,
                ];
            })
            ->where('waiting', '>', 0)
            ->values();
    }

    /** @return array{sent:int, failed:list<string>, left:int} */
    public function send(Training $training, StaffUser $actor): array
    {
        if (! $this->startingSoon()->whereKey($training->id)->exists()) {
            throw ValidationException::withMessages(['training' => 'Reminders can be sent only the day before a training starts.']);
        }

        // Two people pressing the button together must not email everybody twice.
        $lock = Cache::lock('training-reminder:' . $training->id, 300);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['training' => 'Reminders for this training are being sent right now.']);
        }

        // A closed tab must not stop half way with nothing recorded.
        ignore_user_abort(true);
        set_time_limit(300);

        try {
            $waiting = $this->recipients($training, $actor)->whereKeyNot($this->reminded($training)->all())->inRosterOrder()->get();
            $sent = [];
            $failed = [];
            $streak = 0;

            foreach ($waiting->take(self::PER_PRESS) as $participant) {
                try {
                    Mail::to($participant->email)->send(new TrainingReminder($participant, $training));
                    $sent[] = $participant->id;
                    $streak = 0;
                } catch (Throwable $e) {
                    Log::error('[training-reminder] not sent', ['participant' => $participant->id, 'error' => $e->getMessage()]);
                    $failed[$participant->id] = $participant->fullName();

                    if (++$streak >= self::GIVE_UP_AFTER) {
                        break;
                    }
                }
            }

            if ($sent !== [] || $failed !== []) {
                AuditLog::record(
                    self::ACTION,
                    'training',
                    $training->id,
                    after: ['sent' => $sent, 'failed' => array_keys($failed)],
                    detail: sprintf('%d sent, %d failed — %s', count($sent), count($failed), $training->name),
                );
            }

            return ['sent' => count($sent), 'failed' => array_values($failed), 'left' => $waiting->count() - count($sent) - count($failed)];
        } finally {
            $lock->release();
        }
    }

    /**
     * Starting tomorrow; before a weekend, up to and including Monday.
     *
     * @return Builder<Training>
     */
    private function startingSoon(): Builder
    {
        $tomorrow = CarbonImmutable::now('Asia/Manila')->addDay();
        // shortcut: holidays are not known here; before a long weekend the first working day is missed.
        $until = $tomorrow->isWeekend() ? $tomorrow->next('Monday') : $tomorrow;

        return Training::query()
            ->whereDate('start_date', '>=', $tomorrow->toDateString())
            ->whereDate('start_date', '<=', $until->toDateString())
            ->whereNotIn('status_trng', [Training::CYCLE_CANCELLED, Training::CYCLE_SCHEDULED]);
    }

    /**
     * Whoever has a confirmed place and holds this run's own start date: a person
     * moved to other dates must not be told to come on these.
     *
     * @return Builder<Participant>
     */
    private function recipients(Training $training, StaffUser $actor): Builder
    {
        $statuses = [Participant::STATUS_PAID, Participant::STATUS_PROMISSORY_NOTE];

        if ($training->feeLabel() === 'Free') {
            $statuses[] = Participant::STATUS_PENDING;
        }

        return Participant::query()
            ->forTraining($training)
            ->visibleTo($actor)
            ->whereDate('training_start_date', $training->start_date?->toDateString())
            ->whereIn('status', $statuses)
            ->where('email', '<>', '');
    }

    /** @return Collection<int, int> Ids already emailed, by any office, from the audit log. */
    private function reminded(Training $training): Collection
    {
        return DB::table('audit_log')
            ->where('action', self::ACTION)
            ->where('entity_id', (string) $training->id)
            ->pluck('after_json')
            ->flatMap(fn (?string $json): array => json_decode((string) $json, true)['sent'] ?? [])
            ->values();
    }
}
