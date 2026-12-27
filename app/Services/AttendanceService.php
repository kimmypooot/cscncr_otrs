<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Attendance: at face to face trainings by scanning the participant's QR, and at
 * online ones by the participant, who scans the code HRD shows in the session.
 *
 * The QR is a link to a staff page, so any phone camera reads it and staff
 * sign-in is what protects it. Stored in the day1..5_status columns, which the
 * legacy app created for this and never filled.
 */
class AttendanceService
{
    /** shortcut: day1..5_status are all there is, so day 6 onward is not recorded; add a table if a training runs longer. */
    private const MAX_DAYS = 5;

    /** How long one check-in code is on screen. The one before it still works, for whoever was scanning. */
    private const CODE_SECONDS = 300;

    public const STATUSES = ['Present', 'Late', 'Absent', 'Excused'];

    /** The ones that mean the person was there. */
    public const ATTENDED = ['Present', 'Late'];

    public function __construct(private readonly ParticipantService $participants) {}

    public function applies(Participant $participant, ?Training $training): bool
    {
        return self::inPerson($training)
            && ! in_array($participant->status, [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED], true);
    }

    public static function inPerson(?Training $training): bool
    {
        return $training?->start_date !== null && in_array($training->mode, ['Face to Face', 'Hybrid'], true);
    }

    /** Keeps the link from being made up for someone else's id. */
    public function code(Participant|ParticipantProfile $subject): string
    {
        $prefix = $subject instanceof Participant ? 'attendance:' : 'attendance-account:';

        return substr(hash_hmac('sha256', $prefix . $subject->id, config('app.key')), 0, 20);
    }

    /** What the participant's permanent QR code says: the same for every training. */
    public function accountUrl(ParticipantProfile $profile): string
    {
        return route('attendance.scan', [$profile->id, $this->code($profile)]);
    }

    /**
     * What there is to mark today for one account.
     *
     * @return Collection<int,Participant>
     */
    public function today(ParticipantProfile $profile, StaffUser $actor): Collection
    {
        $today = now('Asia/Manila')->toDateString();
        $running = Training::query()->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->pluck('name');

        return Participant::query()
            ->registeredWith($profile->email)
            ->visibleTo($actor)
            ->whereIn('training', $running)
            ->get()
            ->filter(function (Participant $p): bool {
                $training = $this->participants->trainingOf($p);

                return $this->applies($p, $training) && in_array(true, array_column($this->days($p, $training), 'today'), true);
            })
            ->values();
    }

    public function url(Participant $participant): string
    {
        return route('attendance.show', [$participant->id, $this->code($participant)]);
    }

    /** @return list<CarbonInterface> The training's days, as many as there are columns for. */
    public static function dates(Training $training): array
    {
        $dates = [];
        $last = $training->end_date ?? $training->start_date;

        for ($date = $training->start_date; $date !== null && count($dates) < self::MAX_DAYS && $date <= $last; $date = $date->addDay()) {
            $dates[] = $date;
        }

        return $dates;
    }

    /** @return array{status:?string, time:?string} From "Present 08:05 AM", "Late" and so on. */
    public static function read(?string $stored): array
    {
        [$status, $time] = explode(' ', trim((string) $stored), 2) + [1 => null];

        return ['status' => $status === '' ? null : $status, 'time' => $time];
    }

    /** @return list<array{date:string,today:bool,status:?string,time:?string}> One entry per training day. */
    public function days(Participant $participant, Training $training): array
    {
        $days = [];

        foreach (self::dates($training) as $i => $date) {
            $days[] = [
                'date'  => $date->format('F j, Y'),
                'today' => $date->toDateString() === now('Asia/Manila')->toDateString(),
                ...self::read($participant->{'day' . ($i + 1) . '_status'}),
            ];
        }

        return $days;
    }

    /**
     * Marks a day, or takes its mark back when the wrong person was scanned.
     *
     * @param  CarbonInterface|null  $at  When they were scanned, if that was earlier: a phone without internet sends later.
     * @param  string|null  $via  What recorded it, for the activity log.
     * @return bool False when there was nothing to change.
     */
    public function mark(Participant $participant, bool $present, StaffUser $actor, ?CarbonInterface $at = null, ?string $via = null): bool
    {
        $this->participants->assertCanManage($actor, $participant);

        $training = $this->participants->trainingOf($participant);
        $at = ($at ?? now())->copy()->setTimezone('Asia/Manila');
        $day = $this->applies($participant, $training)
            ? self::dayOn($training, $at)
            : null;

        if ($day === null) {
            throw ValidationException::withMessages(['present' => 'Attendance can only be recorded on the day of a face to face training.']);
        }

        return $this->arrive($participant, $day, $present, $actor, $at, $via);
    }

    /** @param  StaffUser|null  $actor  Null when the participant checked in. */
    private function arrive(Participant $participant, int $day, bool $present, ?StaffUser $actor, CarbonInterface $at, ?string $via): bool
    {
        $column = "day{$day}_status";

        return DB::transaction(function () use ($participant, $column, $present, $actor, $at, $via): bool {
            // Locked, because two phones can send the same person at the same moment.
            $participant->setRawAttributes(Participant::query()->lockForUpdate()->findOrFail($participant->id)->getAttributes(), true);
            $before = $participant->{$column};

            // A second scan keeps the first time of arrival, but somebody marked Absent has now arrived.
            if ($present ? in_array(self::read($before)['status'], self::ATTENDED, true) : (string) $before === '') {
                return false;
            }

            $this->save($participant, $column, $present ? 'Present ' . $at->format('h:i A') : '', $actor, $via);

            return true;
        });
    }

    /** Which day of the training a moment falls on, counted from 1. */
    public static function dayOn(Training $training, CarbonInterface $at): ?int
    {
        $date = $at->copy()->setTimezone('Asia/Manila')->toDateString();
        $day = array_search($date, array_map(fn (CarbonInterface $d): string => $d->toDateString(), self::dates($training)), true);

        return $day === false ? null : $day + 1;
    }

    public static function online(Training $training): bool
    {
        return in_array($training->mode, ['Online', 'Hybrid'], true);
    }

    /** The link HRD shows now. It changes, so a picture of it is soon worth nothing. */
    public function checkInUrl(Training $training): string
    {
        $slot = intdiv(now()->getTimestamp(), self::CODE_SECONDS);

        return route('check-in', [$training->id, $slot, $this->checkInCode($training, $slot)]);
    }

    public function acceptsCheckInCode(Training $training, int $slot, string $code): bool
    {
        $current = intdiv(now()->getTimestamp(), self::CODE_SECONDS);

        return in_array($slot, [$current, $current - 1], true)
            && hash_equals($this->checkInCode($training, $slot), $code)
            && self::online($training)
            && self::dayOn($training, now()) !== null;
    }

    private function checkInCode(Training $training, int $slot): string
    {
        return substr(hash_hmac('sha256', "check-in:{$training->id}:{$slot}", config('app.key')), 0, 16);
    }

    /** Paid, on a promissory note, or on a training with no fee. */
    public function mayCheckIn(Participant $participant, Training $training): bool
    {
        return in_array(
            $training->statusLabel($participant->status),
            [Participant::STATUS_PAID, Participant::STATUS_PROMISSORY_NOTE, Participant::STATUS_FREE],
            true,
        );
    }

    /** By the participant, today. The caller has checked whose registration it is and that they scanned the code. */
    public function checkIn(Participant $participant, Training $training): void
    {
        $day = self::online($training) ? self::dayOn($training, now()) : null;

        if ($day === null) {
            throw ValidationException::withMessages(['present' => 'This training is not held today.']);
        }

        if (! $this->mayCheckIn($participant, $training)) {
            throw ValidationException::withMessages(['present' => 'Only people who are paid or on a promissory note can check in.']);
        }

        $this->arrive($participant, $day, true, null, now('Asia/Manila'), 'Checked in online');
    }

    /** Marked by hand on the participants page: any day up to today, in any mode. Null clears the day. */
    public function set(Participant $participant, Training $training, int $day, ?string $status, StaffUser $actor): void
    {
        $date = $this->markableDate($participant, $training, $day, $actor);
        $today = now('Asia/Manila')->toDateString();
        $column = 'day' . $day . '_status';

        if (self::read($participant->{$column})['status'] === $status) {
            return;
        }

        // The time is the time of arrival, which nobody knows for a day already past.
        $time = $date === $today && in_array($status, self::ATTENDED, true) ? now('Asia/Manila')->format(' h:i A') : '';

        $this->save($participant, $column, $status . $time, $actor);
    }

    /** Whether staff can note who had their camera on. False until the table exists. */
    public static function checksCamera(Training $training): bool
    {
        return self::online($training) && Schema::hasTable('camera_checks');
    }

    /** @return array<int, list<int>> The days each participant had the camera on, by participant id. */
    public static function cameraDays(Training $training): array
    {
        return DB::table('camera_checks')->where('training_id', $training->id)->get(['participant_id', 'day'])
            ->groupBy('participant_id')
            ->map(fn (Collection $rows): array => array_values($rows->pluck('day')->map(intval(...))->all()))
            ->all();
    }

    public function setCamera(Participant $participant, Training $training, int $day, bool $on, StaffUser $actor): void
    {
        abort_unless(self::checksCamera($training), 404);
        $this->markableDate($participant, $training, $day, $actor);

        $key = ['training_id' => $training->id, 'participant_id' => $participant->id, 'day' => $day];
        $changed = $on
            ? DB::table('camera_checks')->insertOrIgnore($key + ['checked_by' => $actor->username, 'created_at' => now()])
            : DB::table('camera_checks')->where($key)->delete();

        if ($changed === 0) {
            return;
        }

        AuditLog::record(
            'CAMERA_RECORDED',
            'participant',
            $participant->id,
            ["day{$day}_camera" => ! $on],
            ["day{$day}_camera" => $on],
            $participant->fullName() . ' — ' . $participant->training,
            $actor->username,
        );
    }

    /** The date of a day that can be marked by hand: one that has come, for somebody still on the training. */
    private function markableDate(Participant $participant, Training $training, int $day, StaffUser $actor): string
    {
        $this->participants->assertCanManage($actor, $participant);

        $date = (self::dates($training)[$day - 1] ?? null)?->toDateString();

        if ($date === null || $date > now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages(['day' => 'That day of the training has not come yet.']);
        }

        if (! in_array($participant->status, Participant::HOLDS_SLOT, true)) {
            throw ValidationException::withMessages(['day' => 'This person is no longer on the training.']);
        }

        return $date;
    }

    private function save(Participant $participant, string $column, string $value, ?StaffUser $actor, ?string $via = null): void
    {
        $before = (string) $participant->{$column};
        $participant->forceFill([$column => $value])->save();

        AuditLog::record(
            'ATTENDANCE_RECORDED',
            'participant',
            $participant->id,
            [$column => $before],
            [$column => $value],
            implode(' — ', array_filter([$participant->fullName(), $participant->training, $via])),
            $actor->username ?? 'participant',
        );
    }
}
