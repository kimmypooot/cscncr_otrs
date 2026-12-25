<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A CSC officer authorised to receive training payments.
 *
 * Maps onto `collecting_officer`, a legacy table Laravel does not migrate. The
 * real schema is four columns and nothing else:
 *
 *     id        int(11)      PK, auto_increment
 *     name      varchar(64)  NOT NULL, no DEFAULT
 *     position  varchar(64)  NOT NULL, no DEFAULT
 *     location  varchar(64)  NOT NULL, no DEFAULT
 *
 *     ENGINE=InnoDB  DEFAULT CHARSET=latin1  COLLATE=latin1_swedish_ci
 *
 * No timestamps, no soft-delete column, no `active` flag, no unique index, and
 * no foreign key anywhere. Every consequence below follows from that.
 *
 * ---------------------------------------------------------------------------
 * THE LINK TO PARTICIPANTS IS A NAME, NOT AN ID
 * ---------------------------------------------------------------------------
 *
 * `participants.collecting_officer` is a varchar(64) holding the officer's
 * NAME, written at the moment a payment is recorded. It is a snapshot of what
 * was printed on the receipt, not a reference to this row: nothing in the
 * database keeps the two in step, and renaming or deleting a row here does not
 * reach the 9,303 participant rows that carry a name.
 *
 * That is not hypothetical. Three names on 896 participant rows —
 * "Ma. Teresa Cruz-Lunod" (648), "Roderick J. Romualdo" (174) and
 * "Roderick L. Bronio" (74) — already match NO row in this table, because the
 * legacy delete_co.php removed them with an unconditional DELETE. Those
 * receipts still name a real officer, but there is no longer a record of who
 * that officer was. CollectingOfficerService exists to stop that happening
 * again; see its docblock for the rules.
 *
 * ---------------------------------------------------------------------------
 * NAMES ARE NOT UNIQUE, AND THAT IS CORRECT
 * ---------------------------------------------------------------------------
 *
 * One officer can collect for several field offices, so the same person holds
 * several rows — "Noel V. Salumbides" has three (CCG, DBP, DOH),
 * "Henry B. Peliño" two, and so on; 27 rows cover 21 people. The row's
 * identity is therefore the (name, location) pair, and any reasoning about
 * references has to count rows that still CARRY a name rather than assume one
 * row owns it.
 *
 * @property int $id
 * @property string $name
 * @property string $position
 * @property string $location
 * @property int $id
 * @property string $name
 * @property string $position
 * @property string $location
 */
class CollectingOfficer extends Model
{
    protected $table = 'collecting_officer';

    /** The legacy table has no created_at/updated_at. */
    public $timestamps = false;

    /**
     * No $fillable. Writes go through CollectingOfficerService, which names
     * every column — all three varchars are NOT NULL with no DEFAULT, so an
     * omitted one fails outright under Laravel's strict sql_mode even though
     * the legacy INSERT quietly receives an implicit ''.
     */
    protected $guarded = ['*'];

    /** Columns the write path may set. Mirrors the whole table minus the key. */
    public const WRITABLE = ['name', 'position', 'location'];

    /**
     * The name as it is compared against `participants.collecting_officer`.
     *
     * Trimmed and uppercased explicitly rather than leaning on
     * latin1_swedish_ci being case-insensitive — the same reason Office
     * normalises codes and the participant scope compares UPPER(TRIM(location)).
     * SQLite, which the test suite runs on, compares case-sensitively.
     */
    public function nameKey(): string
    {
        return self::normalizeName($this->name);
    }

    public static function normalizeName(?string $name): string
    {
        return mb_strtoupper(trim((string) $name));
    }

    /**
     * Other rows carrying this row's name — the same person at another office.
     *
     * @param  Builder<self>  $query
     * @param  Builder<self>  $query
     * @return Builder<self>
     * @return Builder<self>
     */
    public function scopeSiblingsOfName(Builder $query, string $name, ?int $exceptId = null): Builder
    {
        $query->whereRaw('UPPER(TRIM(name)) = ?', [self::normalizeName($name)]);

        return $exceptId === null ? $query : $query->whereKeyNot($exceptId);
    }
}
