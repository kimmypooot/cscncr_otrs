<?php

namespace App\Models;

use App\Support\Office;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A registration for a training programme.
 *
 * Maps the legacy `participants` table — 52 columns, 22,866 rows, owned by the
 * legacy app. Laravel does not migrate it.
 *
 * Two properties of this table shape every write, and both are easy to trip
 * over (see RegistrationService for the handling):
 *
 *  1. The table is latin1_swedish_ci, not utf8mb4.
 *  2. Several NOT NULL columns have NO default, and Laravel runs with
 *     `strict => true` while the server's global sql_mode is NOT strict. The
 *     legacy INSERT omits those columns and silently receives MySQL's implicit
 *     defaults; the same INSERT from Laravel errors instead.
 *
 * Deliberately left fully guarded: no $fillable. Registrations are written in
 * exactly one place, RegistrationService, which names every column explicitly.
 * Mass assignment from request input into a 52-column PII table is not
 * something that should be one forgotten validation rule away.
 *
 * @property int $id
 * @property string $fname
 * @property string $mname
 * @property string $lname
 * @property string $email
 * @property string|null $gender
 * @property string $pwd
 * @property int $age
 * @property string $civilstatus
 * @property string $mobileno
 * @property string $salary_grade
 * @property string $positiontitle
 * @property string $position_level
 * @property string $employment_status
 * @property string $agency_unit
 * @property string $agency_name
 * @property string $sector
 * @property string $location
 * @property string $food_restrictions
 * @property string $agency_address
 * @property string $home_address
 * @property string $radioPersonal
 * @property string $radioCharge
 * @property string $radioCert
 * @property string $civil_servant
 * @property string $training
 * @property CarbonImmutable|null $training_start_date
 * @property CarbonImmutable|null $training_end_date
 * @property string $date_training
 * @property string $status_training
 * @property string $status
 * @property string $prime_hrm_discount
 * @property string $orno
 * @property string $ordate
 * @property string|null $or_date
 * @property string $collecting_officer
 * @property string $remarks
 * @property string $proof_file
 * @property string $day1_status
 * @property string $day2_status
 * @property string $day3_status
 * @property string $day4_status
 * @property string $day5_status
 * @property string $day1_file
 * @property string $day2_file
 * @property string $day3_file
 * @property string $day4_file
 * @property string $day5_file
 * @property string $cert_file
 * @property string $timereg
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class Participant extends Model
{
    protected $table = 'participants';

    /** The legacy table tracks its own `timereg` string instead. */
    public $timestamps = false;

    /** Set on every new registration, before HRD has reviewed payment. */
    public const STATUS_PENDING = 'Pending';

    public const STATUS_PAID = 'Paid';

    public const STATUS_PROMISSORY_NOTE = 'Promissory Note';

    public const STATUS_CANCELLED = 'Cancelled';

    public const STATUS_NOT_QUALIFIED = 'Not Qualified';

    /**
     * Payment status is an allowlist, not free text.
     *
     * It decides whether someone is treated as having paid, which makes it the
     * most fraud-sensitive field in the application. These five are exactly the
     * values present in the column today (Paid 17,926 / Pending 3,436 /
     * Promissory Note 1,289 / Cancelled 205 / Not Qualified 10) and exactly the
     * list the legacy endpoint enforces.
     */
    public const PAYMENT_STATUSES = [
        self::STATUS_PAID,
        self::STATUS_PENDING,
        self::STATUS_PROMISSORY_NOTE,
        self::STATUS_CANCELLED,
        self::STATUS_NOT_QUALIFIED,
    ];

    /** How a held slot reads when the training has no fee. Never stored: see Training::statusLabel(). */
    public const STATUS_FREE = 'Free';

    /** The ones that count against a training's slots. */
    public const HOLDS_SLOT = [self::STATUS_PAID, self::STATUS_PENDING, self::STATUS_PROMISSORY_NOTE];

    public const TRAINING_NOT_COMPLETED = 'Not Completed';

    public const TRAINING_COMPLETED = 'Completed';

    public const TRAINING_FOR_COMPLIANCE = 'For Compliance';

    /** @var list<string> */
    public const TRAINING_STATUSES = [
        self::TRAINING_COMPLETED,
        self::TRAINING_NOT_COMPLETED,
        self::TRAINING_FOR_COMPLIANCE,
    ];

    /** The statuses that count as money received. */
    public const SETTLED_STATUSES = [
        self::STATUS_PAID,
    ];

    protected function casts(): array
    {
        return [
            'training_start_date' => 'date',
            'training_end_date'   => 'date',
            'age'                 => 'integer',
        ];
    }

    /**
     * Restrict a query to what a given account is allowed to see.
     *
     * This is the tenant boundary. An HRD administrator sees every
     * participant; a field-office account sees only its own office's rows.
     * **Every participant query made on behalf of a signed-in user must go
     * through this scope** — it is the one place that decision is made, and the
     * legacy app enforces the same rule by comparing $_SESSION['type'] against
     * the requested location on every page.
     *
     * The comparison is on UPPER(location), not on the raw column. 84 rows
     * store "HRep" rather than "HREP", and the legacy app only matches them
     * because latin1_swedish_ci happens to be case-insensitive. Normalising
     * here means the rule holds regardless of collation — including on SQLite,
     * where a plain equality test would silently drop those rows.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, ?StaffUser $user): Builder
    {
        // No user: no participants. Callers must pass an authenticated account;
        // an anonymous caller has no business in this table at all.
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isHrdAdmin()) {
            return $query;
        }

        return $query->whereRaw('UPPER(TRIM(location)) = ?', [Office::normalize($user->type)]);
    }

    /**
     * Everything registered under one (already lowercased) email address.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeRegisteredWith(Builder $query, string $email): Builder
    {
        return $query->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
    }

    /** The office handling this registration, canonicalised. */
    public function officeCode(): string
    {
        return Office::normalize($this->location);
    }

    /** "Santos, Juan Dela" — roster order, as stored. */
    public function fullName(): string
    {
        return trim("{$this->lname}, {$this->fname} {$this->mname}");
    }

    /** @return HasMany<IssuedCertificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(IssuedCertificate::class)->orderBy('id');
    }

    /** @return HasMany<TrainingOutput, $this> */
    public function outputs(): HasMany
    {
        return $this->hasMany(TrainingOutput::class)->orderBy('id');
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /** @return HasMany<RefundRequest, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(RefundRequest::class)->orderBy('id');
    }

    /** @return HasMany<MailedReceipt, $this> */
    public function mailedReceipts(): HasMany
    {
        return $this->hasMany(MailedReceipt::class)->orderBy('id');
    }

    /** @return HasMany<WithdrawalRequest, $this> */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    // ------------------------------------------------------------- querying

    /**
     * The registrations for one run of a training.
     *
     * There is NO training_id column: the legacy table stores the training's
     * name and dates, copied at registration time. A name alone is not enough,
     * because repeat runs share it: certificates for one run would be issued to
     * the people of every run.
     *
     * So: everyone under this name except those holding another run's dates.
     * Dates that match no run at all (the training was rescheduled after they
     * registered) stay included, because hiding a registration is worse than
     * showing it under each run.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForTraining(Builder $query, Training $training): Builder
    {
        $start = $training->start_date?->toDateString();
        $end = $training->end_date?->toDateString();

        $query->where('training', $training->name);

        $otherRuns = Training::query()
            ->where('name', $training->name)
            ->whereKeyNot($training->getKey())
            ->get(['id', 'start_date', 'end_date']);

        foreach ($otherRuns as $run) {
            $runStart = $run->start_date?->toDateString();
            $runEnd = $run->end_date?->toDateString();

            if ($runStart === null || $runEnd === null || [$runStart, $runEnd] === [$start, $end]) {
                continue;
            }

            $query->where(fn (Builder $q) => $q
                ->whereDate('training_start_date', '!=', $runStart)
                ->orWhereDate('training_end_date', '!=', $runEnd)
                ->orWhereNull('training_start_date')
                ->orWhereNull('training_end_date'));
        }

        return $query;
    }

    /**
     * Free-text search across the fields staff actually search by.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term): void {
            foreach (['lname', 'fname', 'mname', 'email', 'agency_name', 'orno'] as $column) {
                $q->orWhere($column, 'like', '%' . $term . '%');
            }
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithPaymentStatus(Builder $query, ?string $status): Builder
    {
        return in_array($status, self::PAYMENT_STATUSES, true)
            ? $query->where('status', $status)
            : $query;
    }

    /**
     * Surname first — how every list in this application is ordered.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInRosterOrder(Builder $query): Builder
    {
        return $query->orderBy('lname')->orderBy('fname');
    }

    // ------------------------------------------------------------ presenting

    /**
     * "SANTOS, JUAN D." — fullName() uppercased.
     *
     * This is the form the legacy upload paths use as a directory name, so it
     * is what SecureStorage paths are built from. Do not "improve" it: an
     * existing participant's files live under the exact string the legacy app
     * produced, and changing it orphans them.
     */
    public function rosterName(): string
    {
        $given = trim($this->fname . ' ' . $this->mname);

        return trim(mb_strtoupper($this->lname) . ', ' . $given, ' ,');
    }

    /**
     * Selects the legacy roster's derived `is_exclusive` flag.
     *
     * Whether this registration came through an Exclusive Registration link
     * rather than the public form. There is no column for it — the legacy
     * fetch_participants_ajax.php derives it with an EXISTS subquery against
     * exclusive_registrations, and this mirrors that exactly. Informational
     * only: it does not affect slots or fees.
     *
     * Kept as an opt-in scope rather than a global select so list queries that
     * never show the flag do not pay for the subquery.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithExclusiveFlag(Builder $query): Builder
    {
        return $query->addSelect([
            'participants.*',
            'is_exclusive' => DB::table('exclusive_registrations')
                ->selectRaw('1')
                ->whereColumn('exclusive_registrations.participant_id', 'participants.id')
                ->where('exclusive_registrations.status', 'USED')
                ->limit(1),
        ]);
    }

    /**
     * True when this seat came from an Exclusive Registration link.
     *
     * Falls back to a direct lookup when the attribute was not selected, so a
     * caller that forgot withExclusiveFlag() gets the right answer rather than
     * a silent false — the detail page loads one row, where the extra query is
     * cheaper than the risk of mislabelling a registration.
     */
    public function isExclusiveRegistration(): bool
    {
        if (array_key_exists('is_exclusive', $this->attributes)) {
            return (bool) $this->attributes['is_exclusive'];
        }

        return DB::table('exclusive_registrations')
            ->where('participant_id', $this->id)
            ->where('status', 'USED')
            ->exists();
    }

    /**
     * The 20% PRIME-HRM rate. Stored as the strings 'Yes'/'No', not a boolean,
     * and NULL on older rows — all three have to read as "no discount".
     */
    public function hasPrimeHrmDiscount(): bool
    {
        return strcasecmp((string) ($this->prime_hrm_discount ?? 'No'), 'Yes') === 0;
    }

    public function hasPaid(): bool
    {
        return in_array($this->status, self::SETTLED_STATUSES, true);
    }

    public function hasCompletedTraining(): bool
    {
        return $this->status_training === self::TRAINING_COMPLETED;
    }

    /**
     * The stored paths of this registration's uploaded files.
     *
     * Values are legacy-style relative paths; resolve them through
     * SecureStorage, never by concatenating onto a directory.
     *
     * @return array<string,string> label => stored path
     */
    public function uploadedFiles(): array
    {
        $files = [];

        if (! empty($this->proof_file)) {
            $files['Proof of payment'] = $this->proof_file;
        }

        foreach (range(1, 5) as $day) {
            $column = 'day' . $day . '_file';

            if (! empty($this->{$column})) {
                $files['Day ' . $day . ' output'] = $this->{$column};
            }
        }

        return $files;
    }
}
