<?php

namespace App\Services;

use App\Models\AttendanceScanner;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use App\Support\Office;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Phones that record attendance at the venue, with or without internet. */
class ScannerService
{
    /** Long enough for a phone that was put away at the last day to send what it holds. */
    private const DAYS_AFTER = 7;

    public function __construct(private readonly AttendanceService $attendance) {}

    /** Null for a training that is not held in person. */
    public static function worksUntil(Training $training): ?CarbonImmutable
    {
        return AttendanceService::inPerson($training)
            ? CarbonImmutable::parse(($training->end_date ?? $training->start_date)->toDateString(), 'Asia/Manila')->addDays(self::DAYS_AFTER)->endOfDay()
            : null;
    }

    /** @return array{AttendanceScanner, string} The link, and its code: kept only as a hash, so this is the one time it can be shown. */
    public function issue(Training $training, StaffUser $actor, ?string $label, bool $practice): array
    {
        $expires = self::worksUntil($training);

        if ($expires === null || $expires->isPast()) {
            throw ValidationException::withMessages(['label' => 'A scanner can only be set up for a face to face or hybrid training that has not ended.']);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $scanner = (new AttendanceScanner)->forceFill([
            'training_id' => $training->id,
            'token'       => Str::random(40),
            'code_hash'   => Hash::make($code),
            'label'       => $label,
            'practice'    => $practice,
            'created_by'  => $actor->id,
            'expires_at'  => $expires->setTimezone(config('app.timezone')),
        ]);
        $scanner->save();
        AuditLog::record('SCANNER_CREATED', 'training', $training->id, after: ['scanner' => $scanner->id, 'label' => $label, 'practice' => $practice], detail: $this->name($scanner) . ' — ' . $training->name);

        return [$scanner, $code];
    }

    public function turnOff(AttendanceScanner $scanner, StaffUser $actor): void
    {
        abort_unless($this->visibleTo($actor)->whereKey($scanner->id)->exists(), 403);

        // Turned off twice keeps the first time.
        if ($scanner->turned_off_at === null) {
            $scanner->forceFill(['turned_off_at' => now()])->save();
            AuditLog::record('SCANNER_TURNED_OFF', 'training', $scanner->training_id, after: ['scanner' => $scanner->id], detail: $this->name($scanner));
        }
    }

    /**
     * HRD sees every link, an office those made by its own accounts.
     *
     * @return Builder<AttendanceScanner>
     */
    public function visibleTo(StaffUser $actor): Builder
    {
        return AttendanceScanner::query()->when(! $actor->isHrdAdmin(), fn (Builder $query) => $query->whereIn(
            'created_by',
            StaffUser::query()->whereRaw('UPPER(TRIM(type)) = ?', [Office::normalize($actor->type)])->pluck('id'),
        ));
    }

    /** What the phone shows instead of the code from then on. Null when the code is wrong. */
    public function unlock(AttendanceScanner $scanner, string $code): ?string
    {
        if ($scanner->state() !== AttendanceScanner::ACTIVE || ! Hash::check($code, $scanner->code_hash)) {
            return null;
        }

        $scanner->forceFill(['last_used_at' => now()])->save();

        return Crypt::encryptString('scanner:' . $scanner->token);
    }

    public function holds(AttendanceScanner $scanner, ?string $grant): bool
    {
        try {
            return hash_equals('scanner:' . $scanner->token, Crypt::decryptString((string) $grant));
        } catch (DecryptException) {
            return false;
        }
    }

    /**
     * Everything the phone needs to recognise people with no internet.
     *
     * @return array<string,mixed>
     */
    public function roster(AttendanceScanner $scanner): array
    {
        $training = $scanner->training;
        $people = $this->people($scanner)->inRosterOrder()->get()->filter(fn (Participant $p): bool => $this->attendance->applies($p, $training));
        $profiles = ParticipantProfile::query()
            ->whereIn('email', $people->map(fn (Participant $p): string => $this->email($p))->unique())
            ->get(['id', 'email'])
            ->keyBy('email');

        return [
            'training'   => ['id' => $training->id, 'name' => $training->name, 'venue' => $training->location],
            'days'       => array_map(fn ($date, int $i): array => ['day' => $i + 1, 'date' => $date->toDateString(), 'label' => $date->format('F j')], $dates = AttendanceService::dates($training), array_keys($dates)),
            'office'     => $scanner->creator->isHrdAdmin() ? null : Office::label($scanner->creator->type),
            'expires_at' => $scanner->expires_at->toIso8601String(),
            'now'        => now()->toIso8601String(),
            'people'     => $people->map(fn (Participant $p): array => [
                'id'     => $p->id,
                'name'   => $p->rosterName(),
                'agency' => $p->agency_name,
                'status' => $training->statusLabel($p->status),
                // Digests only, so a lost phone holds no working QR code.
                'codes'  => array_map(
                    fn (Participant|ParticipantProfile $subject): string => hash('sha256', $this->attendance->code($subject)),
                    array_filter([$p, $profiles->get($this->email($p))]),
                ),
                // Marked by hand for a day already past, it has no time. Absent and Excused can still arrive.
                'days'   => array_map(
                    fn (array $day): ?string => in_array($day['status'], AttendanceService::ATTENDED, true) ? $day['time'] ?? 'time not recorded' : null,
                    $this->attendance->days($p, $training),
                ),
            ])->values(),
        ];
    }

    /**
     * Saves what a phone recorded. Each scan gets its own answer, so one refusal never holds back the rest.
     *
     * @param  list<array{id:string,participant:int,at:string}>  $scans
     * @return list<array{id:string,status:string,message:?string}>
     */
    public function sync(AttendanceScanner $scanner, array $scans): array
    {
        $people = $this->people($scanner)->whereIn('id', array_column($scans, 'participant'))->get()->keyBy('id');
        $scanner->forceFill(['last_used_at' => now()])->save();

        return array_map(function (array $scan) use ($scanner, $people): array {
            $participant = $people->get($scan['participant']);
            $answer = fn (string $status, ?string $message = null): array => ['id' => $scan['id'], 'status' => $status, 'message' => $message];

            if ($participant === null) {
                return $answer('refused', 'No longer on this training\'s list.');
            }
            if ($scanner->practice) {
                return $answer('recorded');
            }

            try {
                $recorded = $this->attendance->mark($participant, true, $scanner->creator, CarbonImmutable::parse($scan['at'])->min(now()), $this->name($scanner));
            } catch (ValidationException $e) {
                return $answer('refused', $e->validator->errors()->first());
            }

            return $answer($recorded ? 'recorded' : 'already');
        }, $scans);
    }

    /** @return Builder<Participant> */
    private function people(AttendanceScanner $scanner): Builder
    {
        return Participant::query()->forTraining($scanner->training)->visibleTo($scanner->creator);
    }

    private function email(Participant $participant): string
    {
        return mb_strtolower(trim((string) $participant->email));
    }

    private function name(AttendanceScanner $scanner): string
    {
        return ($scanner->practice ? 'Practice scanner' : 'Scanner') . ($scanner->label === null ? ' ' . $scanner->id : ' “' . $scanner->label . '”');
    }
}
