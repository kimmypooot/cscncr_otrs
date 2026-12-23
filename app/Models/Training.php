<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
     * When the Training module's write side is ported, declare an explicit
     * $fillable then — and keep `status` out of it unless publishing is
     * genuinely meant to be mass-assignable.
     */

    /** Values of `status_trng`, in cycle order. */
    public const CYCLE_ONGOING_REGISTRATION = 'Ongoing Registration';
    public const CYCLE_ACCEPTING_PAYMENTS   = 'Accepting Payments';
    public const CYCLE_COMPLETED            = 'Completed';

    /** Competency tracks, as the office labels them. */
    public const LEVELS = ['Foundation', 'Leadership and Management', 'Technical'];

    public const MODES = ['Online', 'Face to Face'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date'   => 'date',
            'deadline'   => 'date',
            'slots'      => 'integer',
        ];
    }

    /**
     * The only scope public pages may use.
     *
     * Mirrors the legacy filter exactly. Every public query goes through here
     * so there is one place that decides what the public can see.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'Active');
    }

    /** Whether registration has closed, by the program's own deadline. */
    public function registrationClosed(): bool
    {
        return $this->deadline !== null && $this->deadline->isPast();
    }

    /**
     * Days until registration closes, or null when there is no deadline or it
     * has passed. Drives the one urgent accent on the public register.
     */
    public function daysUntilDeadline(): ?int
    {
        if ($this->deadline === null || $this->deadline->isPast()) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->deadline->startOfDay());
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

    /** Fee as display text. Blank or "0" means no fee is charged. */
    public function feeLabel(): string
    {
        $fee = trim((string) $this->fee);

        if ($fee === '' || $fee === '0' || $fee === '.') {
            return 'No fee';
        }

        return '₱' . $fee;
    }
}
