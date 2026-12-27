<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\SlotRequest;
use App\Models\StaffUser;
use App\Models\Training;
use Illuminate\Support\Facades\DB;

/**
 * The training-registration write path.
 *
 * Port of the legacy root RegistrationService.php. The security-relevant
 * properties of the original are preserved deliberately, and each is noted
 * below — this is the only place in otrs_v2 that writes a participant row.
 *
 * ---------------------------------------------------------------------------
 * Two host-specific hazards this table carries
 * ---------------------------------------------------------------------------
 *
 * 1. STRICT MODE DIVERGENCE. The MySQL server's global sql_mode is NOT strict
 *    (NO_AUTO_CREATE_USER, NO_ENGINE_SUBSTITUTION), but Laravel sets
 *    `strict => true` on its own session. Sixteen NOT NULL columns on
 *    `participants` have no DEFAULT (orno, ordate, collecting_officer, remarks,
 *    proof_file, day1..5_status, day1..5_file, cert_file). The legacy INSERT
 *    omits them and silently receives MySQL's implicit '' defaults. The
 *    identical INSERT issued from Laravel fails outright with "Field 'orno'
 *    doesn't have a default value".
 *
 *    Resolved by naming those columns explicitly below rather than by turning
 *    strict mode off. Strict mode is what stops an over-long name being
 *    silently truncated and a bad date being silently zeroed, and the document
 *    module already relies on it.
 *
 * 2. LATIN1 TABLE. `participants` is latin1_swedish_ci. Under strict mode a
 *    character with no latin1 representation (a curly quote or en dash pasted
 *    from Word, say) raises an error instead of being mangled into '?'. Input
 *    is normalised in RegisterParticipantRequest before it reaches here, so a
 *    participant gets a clear validation message rather than a 500.
 */
class RegistrationService
{
    /**
     * Register a participant for a training.
     *
     * Runs in one transaction and takes a row lock on the training before
     * reading its slot count, so two simultaneous registrations for the last
     * slot cannot both succeed.
     *
     * @param  array<string,mixed>  $data  Validated and formatted input.
     * @param  bool  $bypassCapacity  MUST NEVER be derived from client input.
     *                                True only for a slot already held for this person, as
     *                                SlotService::claim() says. Ordinary registration always
     *                                passes false.
     * @param  StaffUser|null  $staff  Set when staff add someone by hand. The
     *                                 training need not be published or before its deadline, as in the
     *                                 legacy app, but slots still count.
     * @return array{success:false, message:string}|array{success:true, message:string, participant:Participant}
     */
    public function register(array $data, bool $bypassCapacity = false, ?StaffUser $staff = null): array
    {
        return DB::transaction(function () use ($data, $bypassCapacity, $staff) {
            // Lock the training row before reading slots. The legacy query also
            // matched on name/start/end from the form; matching on the id the
            // client submitted is equivalent and simpler, because every field
            // written below is taken from this row rather than from the form.
            $training = Training::query()
                ->when($staff === null, fn ($query) => $query->published())
                ->whereKey($data['training_id'])
                ->lockForUpdate()
                ->first();

            if ($training === null) {
                return [
                    'success' => false,
                    'message' => 'That training is not open for registration.',
                ];
            }

            // Training identity always comes from the locked row, never from
            // the request. This is the load-bearing property of the original:
            // a client cannot point a registration at a different programme by
            // tampering with hidden fields.
            $trainingName  = $training->name;
            $trainingStart = $training->start_date?->toDateString();
            $trainingEnd   = $training->end_date?->toDateString();

            if ($this->alreadyRegistered($data, $trainingName, $trainingStart, $trainingEnd)) {
                return [
                    'success' => false,
                    'message' => $staff === null
                        ? 'You are already registered for this training.'
                        : 'This participant is already registered for this training.',
                ];
            }

            if (! $bypassCapacity) {
                if ($staff === null && $training->registrationClosed()) {
                    return [
                        'success' => false,
                        'message' => 'Registration for this training has closed.',
                    ];
                }

                // While others wait for a slot, one that comes free is theirs first.
                if ((int) $training->slots <= 0 || ($staff === null && SlotRequest::query()->queue($training->id)->exists())) {
                    return [
                        'success' => false,
                        'message' => 'This training has no remaining slots.',
                    ];
                }

                // Conditional decrement: the WHERE clause is the guard, so the
                // count can never be driven below zero even if the lock above
                // were ever removed.
                $reserved = DB::table('trainings')
                    ->where('id', $training->id)
                    ->where('slots', '>', 0)
                    ->decrement('slots');

                if ($reserved === 0) {
                    return [
                        'success' => false,
                        'message' => 'This training filled up while you were registering.',
                    ];
                }
            }

            $participant = Participant::query()->forceCreate(
                $this->row($data, $training, $trainingName, $trainingStart, $trainingEnd)
            );

            return [
                'success'     => true,
                'message'     => 'Registration received.',
                'participant' => $participant,
            ];
        });
    }

    /**
     * Whether somebody of this name is on this run already, whatever became of it.
     *
     * @param  array<string, mixed>  $person
     */
    public function has(Training $training, array $person): bool
    {
        return isset($person['fname'], $person['lname'])
            && $this->alreadyRegistered($person, $training->name, $training->start_date?->toDateString(), $training->end_date?->toDateString());
    }

    /**
     * The legacy duplicate rule: same first and last name on the same
     * programme run. Note it is not keyed on email — two people sharing a name
     * in the same agency would collide. That is the existing behaviour across
     * 22,866 rows and changing it is a policy decision for the office, not a
     * refactor, so it is preserved exactly.
     *
     * @param  array<string, mixed>  $data
     */
    private function alreadyRegistered(
        array $data,
        string $trainingName,
        ?string $start,
        ?string $end,
    ): bool {
        $query = Participant::query()
            ->where('fname', $data['fname'])
            ->where('lname', $data['lname'])
            ->where('training', $trainingName);

        // whereDate, not a plain equality: these are date columns, and an
        // equality test against a 'Y-m-d' string silently depends on how the
        // driver stored the value. whereDate compares the date part on both
        // MySQL and SQLite, so the duplicate rule cannot quietly stop matching.
        $start === null ? $query->whereNull('training_start_date') : $query->whereDate('training_start_date', $start);
        $end === null ? $query->whereNull('training_end_date') : $query->whereDate('training_end_date', $end);

        return $query->exists();
    }

    /**
     * Build the complete row.
     *
     * Every column is named, including the sixteen NOT NULL columns with no
     * default that only exist to be filled in later by HRD (official receipt,
     * daily attendance, certificate). They are written as '' — the same value
     * MySQL's implicit default gives the legacy path — so a row created here is
     * indistinguishable from a row created there.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function row(
        array $data,
        Training $training,
        string $trainingName,
        ?string $start,
        ?string $end,
    ): array {
        return [
            // --- Identity ---
            'fname'  => $data['fname'],
            'mname'  => $data['mname'],
            'lname'  => $data['lname'],
            'email'  => $data['email'],
            'gender' => $data['gender'],
            'pwd'    => $data['pwd'],
            'age'    => $data['age'],

            'civilstatus' => $data['civilstatus'],
            'mobileno'    => $data['mobileno'],

            // --- Employment ---
            'salary_grade'      => $data['salary_grade'],
            'positiontitle'     => $data['positiontitle'],
            'position_level'    => $data['position_level'],
            'employment_status' => $data['employment_status'],
            'agency_unit'       => $data['agency_unit'],
            'agency_name'       => $data['agency_name'],
            'sector'            => $data['sector'],
            'location'          => $data['location'],
            // The legacy form collects this but its INSERT leaves it out, so it
            // is '' on all 22,866 existing rows. Nothing reads it. Storing the
            // value the form already gathered is strictly better than dropping
            // it, and cannot affect the legacy app.
            'civil_servant'     => $data['civil_servant'],

            'food_restrictions' => $data['food_restrictions'],
            'agency_address'    => $data['agency_address'],
            'home_address'      => $data['home_address'],

            // --- Consent. Validation requires all three to be 'Yes'. ---
            'radioPersonal' => $data['radioPersonal'],
            'radioCharge'   => $data['radioCharge'],
            'radioCert'     => $data['radioCert'],

            // --- Programme, taken from the locked row only ---
            'training'            => $trainingName,
            'training_start_date' => $start,
            'training_end_date'   => $end,
            'date_training'       => self::formatTrainingDate($start, $end),

            // --- Initial state ---
            'status_training' => Participant::TRAINING_NOT_COMPLETED,
            'status'          => Participant::STATUS_PENDING,
            // Manila time, like every row the legacy app wrote; the app itself runs in UTC.
            'timereg'         => now('Asia/Manila')->format('Y-m-d H:i:s'),
            'ip_address'      => request()->ip(),
            'user_agent'      => substr((string) request()->userAgent(), 0, 255),

            // --- NOT NULL, no default: filled in later by HRD ---
            'orno'               => '',
            'ordate'             => '',
            'collecting_officer' => '',
            'remarks'            => '',
            'proof_file'         => '',
            'day1_status'        => '',
            'day2_status'        => '',
            'day3_status'        => '',
            'day4_status'        => '',
            'day5_status'        => '',
            'day1_file'          => '',
            'day2_file'          => '',
            'day3_file'          => '',
            'day4_file'          => '',
            'day5_file'          => '',
            'cert_file'          => '',
        ];
    }

    /**
     * The display string the whole site shows for a programme's dates, e.g.
     * "August 26, 2026", "August 26-28, 2026", or
     * "August 26, 2026 - September 2, 2026".
     *
     * Ported verbatim from legacy TrainingUtils::formatTrainingDate so rows
     * written here read identically to the 22,866 already stored. Note this is
     * a different format from Training::dateRange(), which is what the new
     * public pages display; this one exists to match stored data.
     */
    public static function formatTrainingDate(?string $start, ?string $end): string
    {
        if (empty($start)) {
            return 'TBA';
        }

        $startDate = new \DateTime($start);

        if (empty($end) || $start === $end) {
            return $startDate->format('F d, Y');
        }

        $endDate = new \DateTime($end);

        if ($startDate->format('F Y') === $endDate->format('F Y')) {
            return $startDate->format('F d') . '-' . $endDate->format('d, Y');
        }

        return $startDate->format('F d, Y') . ' - ' . $endDate->format('F d, Y');
    }
}
