<?php

namespace App\Models;

use App\Support\PublicCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A learning and development program.
 *
 * Maps onto the legacy `trainings` table, which Laravel does not migrate —
 * schema changes still go through ../migrations/*.sql until the Training module
 * is fully ported.
 *
 * Two status columns, which is confusing and worth stating plainly:
 *
 *   - `status`      — the PUBLISH gate. The legacy public site queries
 *                     `WHERE status = 'Active'` and nothing else. Anything not
 *                     'Active' is invisible to the public, whatever
 *                     `status_trng` says.
 *   - `status_trng` — where the program is in its own cycle: Ongoing
 *                     Registration, Accepting Payments, or Completed. This is
 *                     editorial detail shown ON a published row; it does NOT
 *                     publish anything by itself.
 *
 * As of 2026-12-22 all 90 rows are `status = 'Inactive'`, so the public
 * register is legitimately empty even though 61 rows still say "Ongoing
 * Registration". Do not "fix" that by widening the published() scope — which
 * programs the public can see is the office's decision, not a bug.
 *
 * `fee` is a VARCHAR holding values like "3,200" (and sometimes blank), not a
 * decimal. Treat it as display text; do not cast or arithmetic on it.
 *
 * @property int $id
 * @property string $name
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 * @property string $link
 * @property CarbonImmutable|null $deadline
 * @property string $location
 * @property string $fee
 * @property string $mode
 * @property string $special_event
 * @property string $status_trng
 * @property string $target
 * @property string $level
 * @property int|null $slots
 * @property string $description
 * @property string $status
 * @property bool $allow_late_registration
 * @property string $pillar
 */
class Training extends Model
{
    protected $table = 'trainings';

    /** The legacy table has no created_at/updated_at. */
    public $timestamps = false;

    /**
     * Deliberately left fully guarded: no $fillable.
     *
     * otrs_v2 only READS trainings — the legacy admin still owns every write to
     * this table. Leaving mass assignment closed means a future controller
     * cannot quietly start writing rows (including `status`, the publish gate)
     * from request input without someone first opening it on purpose. Tests
     * that need rows seed them with forceCreate().
     *
     * The write side is now ported (TrainingService), and it is STILL fully
     * guarded: the service names every column itself, and `status` — the
     * publish gate — is never taken from a form at all. It changes only through
     * TrainingService::publish()/unpublish(), which exist so that putting a
     * programme in front of the public is its own audited act rather than a
     * field somebody can fill in by accident.
     */

    /** The two values of `status`, the publish gate. */
    public const STATUS_PUBLISHED   = 'Active';

    public const STATUS_UNPUBLISHED = 'Inactive';

    /** Values of `status_trng`, in cycle order. */
    public const CYCLE_ONGOING_REGISTRATION = 'Ongoing Registration';

    public const CYCLE_ACCEPTING_PAYMENTS   = 'Accepting Payments';

    public const CYCLE_COMPLETED            = 'Completed';

    /**
     * Two further labels the HRD entry form has always offered.
     *
     * No row carries either today (61 Ongoing Registration / 17 Completed /
     * 12 Accepting Payments), which is why PublicSiteController's filter row
     * lists only the three above — a filter chip that can match nothing is
     * noise. They are still valid values to SET, so the admin vocabulary has to
     * include them or editing a programme would silently narrow the choice the
     * legacy screen gave.
     */
    public const CYCLE_CANCELLED = 'Cancelled';

    public const CYCLE_SCHEDULED = 'Scheduled Until Further Notice';

    /** The closed vocabulary of `status_trng`, as the HRD form offers it. */
    public const CYCLES = [
        self::CYCLE_ONGOING_REGISTRATION,
        self::CYCLE_ACCEPTING_PAYMENTS,
        self::CYCLE_CANCELLED,
        self::CYCLE_SCHEDULED,
        self::CYCLE_COMPLETED,
    ];

    /** Competency tracks, as the office labels them. */
    public const LEVELS = ['Foundation', 'Leadership and Management', 'Technical'];

    /** Training pillars. Blank on trainings created before the field existed. */
    public const PILLARS = [
        'Public Service Values',
        'Leadership',
        'Organizational Development & Strategic',
    ];

    /**
     * The pillars on offer: none until ../migrations/2026-12-23_trainings_pillar.sql
     * has been run, which keeps the field out of the form and out of every write.
     *
     * @return list<string>
     */
    public static function availablePillars(): array
    {
        return Schema::hasColumn('trainings', 'pillar') ? self::PILLARS : [];
    }

    /**
     * The public register's mode FILTER vocabulary — the modes rows actually
     * carry today (89 Online, 1 Face to Face). A filter chip that can match
     * nothing is noise, which is why this is not simply ENTRY_MODES.
     */
    public const MODES = ['Online', 'Face to Face'];

    /**
     * Every mode the HRD entry form offers: a superset of MODES.
     *
     * 'Hybrid' is here because the legacy entry form has always offered it, so
     * leaving it out would mean a programme HRD can create in the old screen
     * and not in this one. Note the consequence while no row uses it: a Hybrid
     * programme would be publishable but not filterable by mode on the public
     * register, because MODES above does not list it. Add it there when the
     * first Hybrid programme is published.
     */
    public const ENTRY_MODES = ['Online', 'Face to Face', 'Hybrid'];

    /** What the public pages keep in PublicCache. */
    public const CACHED = 'trainings';

    /** So what HRD changes here shows at once. Slots taken in bulk show within about a minute. */
    protected static function booted(): void
    {
        static::saved(fn () => PublicCache::forget(self::CACHED));
        static::deleted(fn () => PublicCache::forget(self::CACHED));
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date'   => 'date',
            'deadline'   => 'date',
            'slots'      => 'integer',
            'allow_late_registration' => 'boolean',
        ];
    }

    /**
     * The only scope public pages may use.
     *
     * Mirrors the legacy filter exactly. Every public query goes through here
     * so there is one place that decides what the public can see.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * What is coming up, soonest at the top; then undated ones; then those already over.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSoonestFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN COALESCE(end_date, start_date) < ? THEN 2 WHEN start_date IS NULL THEN 1 ELSE 0 END', [now('Asia/Manila')->toDateString()])
            ->orderBy('start_date')
            ->orderBy('deadline');
    }

    /**
     * The complement, for the HRD management screen only.
     *
     * Deliberately NOT `whereNot('status', 'Active')`: `status` is a plain
     * varchar with no constraint, so a stray third value would otherwise show
     * up as "unpublished" and look safe. Anything that is not exactly
     * 'Inactive' is listed by its own stored value instead.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnpublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_UNPUBLISHED);
    }

    /** The link for joining online; older rows hold '.' for none. */
    public function joinLink(): ?string
    {
        return $this->mode !== 'Face to Face' && str_starts_with((string) $this->link, 'https://') ? $this->link : null;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * Why this programme cannot go on the public catalogue, if it cannot.
     *
     * Publishing is a real-world act — it puts a programme in front of the
     * public and opens registration — so it is gated on the record being
     * complete rather than merely saved. Every one of these columns is NOT NULL
     * in the legacy schema and renders on the public card; a blank one would
     * publish an obviously unfinished entry.
     *
     * The deadline check is the other half: the legacy screen used to run
     * `UPDATE trainings SET status='Inactive' WHERE deadline <= CURDATE()` on
     * every page view, so publishing an already-expired programme there was
     * undone the moment anyone looked at the page. Refusing it outright is the
     * same outcome, said out loud.
     *
     * @return list<string>
     */
    public function publishingBlockers(): array
    {
        $blockers = [];

        foreach ([
            'name'        => 'a name',
            'location'    => 'a venue',
            'fee'         => 'a registration fee',
            'mode'        => 'a mode of delivery',
            'target'      => 'target participants',
            'level'       => 'a curriculum area',
            'description' => 'a description',
            'status_trng' => 'a training status',
        ] as $column => $label) {
            if (trim((string) $this->{$column}) === '') {
                $blockers[] = 'It has no ' . $label . '.';
            }
        }

        if ($this->start_date === null || $this->end_date === null) {
            $blockers[] = 'It has no start and end date.';
        }

        if ($this->deadline === null) {
            $blockers[] = 'It has no registration deadline.';
        } elseif ($this->registrationClosed()) {
            $blockers[] = 'Its registration deadline has already passed. To show it anyway, edit it '
                . 'and allow registration after the deadline (possible until its start date).';
        }

        if ((int) $this->slots <= 0) {
            $blockers[] = 'It has no remaining slots.';
        }

        return $blockers;
    }

    /** Whether the deadline is behind us. The deadline day itself is still open, by Manila's calendar. */
    public function deadlinePassed(): bool
    {
        return $this->deadline !== null
            && $this->deadline->toDateString() < now('Asia/Manila')->toDateString();
    }

    /**
     * Whether management's override is what keeps registration open right now.
     * It lasts through the start date: nobody registers for a training already
     * under way.
     */
    public function acceptsLateRegistration(): bool
    {
        return $this->allow_late_registration
            && $this->deadlinePassed()
            && $this->start_date !== null
            && $this->start_date->toDateString() >= now('Asia/Manila')->toDateString();
    }

    /** Whether registration has closed: past the deadline, with no override in force. */
    public function registrationClosed(): bool
    {
        return $this->deadlinePassed() && ! $this->acceptsLateRegistration();
    }

    /**
     * Days until registration closes, or null when there is no deadline or it
     * has passed. Drives the one urgent accent on the public register.
     */
    public function daysUntilDeadline(): ?int
    {
        if ($this->deadline === null || $this->deadlinePassed()) {
            return null;
        }

        return (int) now()->parse(now('Asia/Manila')->toDateString())->diffInDays($this->deadline->toDateString());
    }

    /**
     * "2–5 March 2026", or a single date when it starts and ends the same day.
     * Collapses a shared month and year rather than repeating them.
     */
    public function dateRange(): string
    {
        if ($this->start_date === null) {
            return 'Dates to be announced';
        }

        $end = $this->end_date;

        if ($end === null || $end->isSameDay($this->start_date)) {
            return $this->start_date->format('j F Y');
        }

        if ($end->isSameMonth($this->start_date)) {
            return $this->start_date->format('j') . '–' . $end->format('j F Y');
        }

        if ($end->isSameYear($this->start_date)) {
            return $this->start_date->format('j M') . ' – ' . $end->format('j M Y');
        }

        return $this->start_date->format('j M Y') . ' – ' . $end->format('j M Y');
    }

    /**
     * Identifies one run of a training. Registrations hold no training id, only
     * its name and dates, and the database compares names case-insensitively.
     */
    public static function runKey(?string $name, mixed $start, mixed $end): string
    {
        return mb_strtolower(trim((string) $name))
            . '|' . substr((string) $start, 0, 10) . '|' . substr((string) $end, 0, 10);
    }

    /** A stored fee as a number, for reports: the column holds both "3200" and "3,200". */
    public static function feeAmount(?string $fee): float
    {
        return (float) preg_replace('/[^0-9.]/', '', (string) $fee);
    }

    /** What these people owe or paid. The PRIME-HRM discount is 20% of the fee. */
    public static function amountDue(float $fee, int $people, int $discounted): float
    {
        return round($fee * ($people - 0.2 * $discounted), 2);
    }

    /**
     * The top of every staff page about this training.
     *
     * @return array{id:int, name:string, start:?string, end:?string, mode:?string, location:?string, fee:string, outputs:bool}
     */
    public function heading(): array
    {
        return [
            'id'       => $this->id,
            'name'     => $this->name,
            'start'    => $this->start_date?->toDateString(),
            'end'      => $this->end_date?->toDateString(),
            'mode'     => $this->mode,
            'location' => $this->location,
            'fee'      => $this->feeLabel(),
            'outputs'  => $this->collectsOutputs(),
            'special'  => $this->isSpecialEvent(),
        ];
    }

    /** 'Yes' or blank in the legacy column. */
    public function isSpecialEvent(): bool
    {
        return trim((string) $this->special_event) !== '';
    }

    /** Whether HRD asks for a file for each training day. */
    public function collectsOutputs(): bool
    {
        return DB::table('output_trainings')->where('training_id', $this->id)->exists();
    }

    /** A payment status as staff read it: nobody owes or pays for a free training. */
    public function statusLabel(string $status): string
    {
        return $this->feeLabel() === 'Free' && in_array($status, Participant::HOLDS_SLOT, true)
            ? Participant::STATUS_FREE
            : $status;
    }

    /** Fee as display text. Blank or "0" means no fee is charged. */
    public function feeLabel(): string
    {
        $fee = trim((string) $this->fee);

        if ($fee === '' || $fee === '0' || $fee === '.') {
            return 'Free';
        }

        // The old OTRS stored both "3200" and "3,200".
        $digits = str_replace(',', '', $fee);

        return '₱' . (ctype_digit($digits) ? number_format((int) $digits) : $fee);
    }
}
