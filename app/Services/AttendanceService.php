<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Attendance at face to face trainings, taken by scanning the participant's QR.
 *
 * The QR is a link to a staff page, so any phone camera reads it and staff
 * sign-in is what protects it. Stored in the day1..5_status columns, which the
 * legacy app created for this and never filled.
 */
class AttendanceService
{
    /** shortcut: day1..5_status are all there is, so day 6 onward is not recorded; add a table if a training runs longer. */
    private const MAX_DAYS = 5;

    public function __construct(private readonly ParticipantService $participants) {}

    public function applies(Participant $participant, ?Training $training): bool
    {
        return $training?->start_date !== null
            && in_array($training->mode, ['Face to Face', 'Hybrid'], true)
            && ! in_array($participant->status, [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED], true);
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

    /** @return list<array{date:string,today:bool,time:?string}> One entry per training day. */
    public function days(Participant $participant, Training $training): array
    {
        $days = [];

        foreach (self::dates($training) as $i => $date) {
            $days[] = [
                'date'  => $date->format('F j, Y'),
                'today' => $date->toDateString() === now('Asia/Manila')->toDateString(),
                // Stored as "Present 08:05 AM".
                'time'  => str_replace('Present ', '', (string) $participant->{'day' . ($i + 1) . '_status'}) ?: null,
            ];
        }

        return $days;
    }

    /** Marks today, or takes today's mark back when the wrong person was scanned. */
    public function mark(Participant $participant, bool $present, StaffUser $actor): void
    {
        $this->participants->assertCanManage($actor, $participant);

        $training = $this->participants->trainingOf($participant);
        $today = $this->applies($participant, $training)
            ? array_search(true, array_column($this->days($participant, $training), 'today'), true)
            : false;

        if ($today === false) {
            throw ValidationException::withMessages(['present' => 'Attendance can only be recorded on the day of a face to face training.']);
        }

        $column = 'day' . ($today + 1) . '_status';
        $before = (string) $participant->{$column};

        // A second scan keeps the first time of arrival.
        if ($present === ($before !== '')) {
            return;
        }

        $participant->forceFill([$column => $present ? 'Present ' . now('Asia/Manila')->format('h:i A') : ''])->save();

        AuditLog::recordChange(
            'ATTENDANCE_RECORDED',
            'participant',
            $participant->id,
            [$column => $before],
            [$column => $participant->{$column}],
            detail: $participant->fullName() . ' — ' . $participant->training,
        );
    }
}
