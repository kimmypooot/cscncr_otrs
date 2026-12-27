<?php

namespace App\Services;

use App\Mail\TrainingReminder;
use App\Models\EmailLog;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\StaffUser;
use App\Models\Training;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
                $waiting = $everyone->diff($this->recorded($training, 'sent'))->count();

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
            // Whoever failed before goes last, so a few bad addresses cannot hold up everybody else.
            $failedBefore = $this->recorded($training, 'failed');
            $waiting = $this->recipients($training, $actor)->whereKeyNot($this->recorded($training, 'sent')->all())->inRosterOrder()->get()
                ->sortBy(fn (Participant $p): bool => $failedBefore->contains($p->id));
            $sent = [];
            $failed = [];
            $streak = 0;

            foreach ($waiting->take(self::PER_PRESS) as $participant) {
                try {
                    EmailLog::send($participant->email, new TrainingReminder($participant, $training), $participant);
                    $sent[] = $participant->id;
                    ParticipantNotification::tell($participant->id, 'Your training starts soon', $training->name, $training->dateRange() . '. My Trainings shows how to join.');
                    $streak = 0;

                    if (! $this->remember($training, 'sent', $participant)) {
                        throw ValidationException::withMessages(['training' => 'Stopped after ' . count($sent) . ' email(s): the audit log could not be written, so people could be reminded twice. Please tell the administrator.']);
                    }
                } catch (ValidationException $e) {
                    throw $e;
                } catch (Throwable $e) {
                    Log::error('[training-reminder] not sent', ['participant' => $participant->id, 'error' => $e->getMessage()]);
                    $failed[] = $participant->fullName();
                    $this->remember($training, 'failed', $participant);

                    if (++$streak >= self::GIVE_UP_AFTER) {
                        break;
                    }
                }
            }

            return ['sent' => count($sent), 'failed' => $failed, 'left' => $waiting->count() - count($sent) - count($failed)];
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

    /** One row per person, straight after their email: a request cut short must not lose who was reminded. */
    private function remember(Training $training, string $outcome, Participant $participant): bool
    {
        $after = ['date' => $training->start_date?->toDateString(), $outcome => $participant->id];

        AuditLog::record(
            self::ACTION,
            'training',
            $training->id,
            after: $after,
            detail: "Reminder {$outcome}: {$participant->fullName()} — {$training->name}",
        );

        // The audit log never reports a failed write, so look.
        return DB::table('audit_log')->where('action', self::ACTION)->where('after_json', json_encode($after))->exists();
    }

    /**
     * Registrations already tried for this start date, by any office. By date and not by
     * training, so a postponed run is reminded again and a run listed twice is not.
     *
     * @return Collection<int, int>
     */
    private function recorded(Training $training, string $outcome): Collection
    {
        $prefix = '{"date":"' . $training->start_date?->toDateString() . '","' . $outcome . '":';

        return DB::table('audit_log')
            ->where('action', self::ACTION)
            ->where('after_json', 'like', $prefix . '%')
            ->pluck('after_json')
            ->map(fn (string $json): int => (int) json_decode($json, true)[$outcome])
            ->values();
    }
}
