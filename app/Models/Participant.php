<?php

namespace App\Models;

use App\Models\StaffUser;
use App\Support\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
 */
class Participant extends Model
{
    protected $table = 'participants';

    /** The legacy table tracks its own `timereg` string instead. */
    public $timestamps = false;

    /** Set on every new registration, before HRD has reviewed payment. */
    public const STATUS_PENDING = 'Pending';

    public const TRAINING_NOT_COMPLETED = 'Not Completed';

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

    /** The office handling this registration, canonicalised. */
    public function officeCode(): string
    {
        return Office::normalize($this->location);
    }

    public function fullName(): string
    {
        return trim("{$this->lname}, {$this->fname} {$this->mname}");
    }
}
