<?php

namespace App\Services;

use App\Models\CollectingOfficer;
use App\Models\StaffUser;
use App\Support\Office;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The write path for collecting officers.
 *
 * Three rows of four columns is a trivial CRUD screen right up until you notice
 * what the `name` column is load-bearing for. `participants.collecting_officer`
 * stores the officer's NAME, written onto the row when a payment is recorded
 * and printed on the receipt. There is no foreign key, no cascade, and no
 * database-side agreement between the two tables at all.
 *
 * ---------------------------------------------------------------------------
 * WHAT THAT MEANS, MEASURED AGAINST THE REAL DATA (2026-12-23)
 * ---------------------------------------------------------------------------
 *
 *   27 officer rows, 21 distinct people, every one of them referenced.
 *   9,303 of 22,866 participant rows carry a collecting officer's name
 *   (the other 13,563 hold '' — nobody has recorded a payment for them).
 *   Per-officer references run from 5 (Jane B. Savedra, UP) to 1,645
 *   (Imelda R. Banzon, MANILA).
 *   896 of those rows ALREADY name an officer this table no longer has:
 *   Ma. Teresa Cruz-Lunod (648), Roderick J. Romualdo (174),
 *   Roderick L. Bronio (74) — legacy delete_co.php deleted them with an
 *   unconditional DELETE and nothing noticed.
 *
 * So the failure mode this service exists to prevent has already happened once,
 * to 896 receipts.
 *
 * ---------------------------------------------------------------------------
 * THE RULES, AND WHY THESE AND NOT OTHERS
 * ---------------------------------------------------------------------------
 *
 * The governing judgement is that `participants.collecting_officer` is a
 * HISTORICAL RECORD — what the receipt says — and this table is the pick list
 * used to fill it in. The pick list may be maintained; the receipts may not be
 * rewritten by accident.
 *
 *  DELETE is refused when it would strand a receipt. Concretely: refused when
 *  participant rows still carry this row's name AND no other officer row
 *  carries that name either, because after the delete those receipts would name
 *  somebody the system can no longer identify. Deleting one of several rows for
 *  the same person is fine — the name still resolves. This mirrors the Document
 *  module's "hard delete is DRAFT-only" rule: anything that ever reached the
 *  real world stops being deletable.
 *
 *    Rejected alternative: delete the row and NULL/blank the participant rows.
 *    That destroys the only record of who took the money on 9,303 payments to
 *    tidy up a 27-row list. Rejected alternative: cascade-delete participants.
 *    Not even arguable.
 *
 *  RENAME never rewrites receipts silently. A name change is allowed outright
 *  when it cannot strand anything (no references, or a sibling row still
 *  carries the old name). When it WOULD strand receipts, the caller must say so
 *  explicitly via $rewriteReferences, and then both halves happen in one
 *  transaction: the officer row is renamed and every participant row carrying
 *  the old name is updated to the new one, audited as its own entry with the
 *  count. That is the right behaviour for the case that actually comes up — a
 *  misspelling, where the receipts are wrong too — and it is impossible to
 *  trigger by accident.
 *
 *    Rejected alternative: always cascade. A genuine change of name (marriage,
 *    a correction that applies going forward only) would retroactively falsify
 *    receipts that were printed with the old name. For that case the right move
 *    is a NEW row, leaving the old one as the historical record, and the UI
 *    says so.
 *
 *  POSITION and LOCATION are freely editable and never cascade. Neither is part
 *  of the link, and `participants` keeps its own `location`.
 *
 * Everything here is HRD-only; the routes are behind the `hrd` middleware and
 * assertHrd() re-checks, because middleware guards a route and this guards the
 * action.
 */
class CollectingOfficerService
{
    /** @var array<string,string> Fold these before they reach a latin1 column. */
    private const LATIN1_FOLD = [
        "\u{2018}" => "'",  "\u{2019}" => "'",  "\u{201A}" => "'",
        "\u{201C}" => '"',  "\u{201D}" => '"',  "\u{201E}" => '"',
        "\u{2013}" => '-',  "\u{2014}" => '-',  "\u{2212}" => '-',
        "\u{2026}" => '...', "\u{00A0}" => ' ', "\u{2022}" => '-',
        "\u{02BC}" => "'",  "\u{2032}" => "'",  "\u{2033}" => '"',
    ];

    /**
     * Only HRD maintains this list.
     *
     * A field office recording a payment PICKS from it (legacy
     * fetch_co_dropdown.php, locked to the caller's own office), but a name
     * written onto receipts across all 25 offices is not one office's to edit.
     */
    public function assertHrd(?StaffUser $user): void
    {
        abort_unless($user instanceof StaffUser && $user->isHrdAdmin(), 403);
    }

    /**
     * How many participant rows carry each officer name, keyed by UPPER(TRIM()).
     *
     * One grouped query rather than one per officer: at 27 officers the N+1
     * would be 27 full scans of a 22,866-row table with no index on
     * `collecting_officer`. Still a full scan once, which is fine at this size
     * and would not be at ten times it — if this screen ever gets slow, the fix
     * is an index on `participants.collecting_officer`, not a cache.
     *
     * @return array<string,int>
     */
    public function referenceCounts(): array
    {
        $rows = DB::table('participants')
            ->selectRaw('UPPER(TRIM(collecting_officer)) AS officer_name, COUNT(*) AS total')
            ->whereRaw("TRIM(collecting_officer) <> ''")
            ->groupBy('officer_name')
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row->officer_name] = (int) $row->total;
        }

        return $counts;
    }

    /** Participant rows carrying one specific name. */
    public function referenceCount(string $name): int
    {
        return DB::table('participants')
            ->whereRaw('UPPER(TRIM(collecting_officer)) = ?', [CollectingOfficer::normalizeName($name)])
            ->count();
    }

    /**
     * Names printed on receipts that no officer row accounts for.
     *
     * Surfaced in the UI deliberately. 896 rows are in this state today and
     * nothing in the legacy app ever said so; leaving it invisible is how it
     * got to 896. Re-adding an officer with the matching name reconciles them.
     *
     * @return list<array{name:string,participants:int}>
     */
    public function unmatchedReceiptNames(): array
    {
        $known = CollectingOfficer::query()->pluck('name')
            ->map(fn ($name) => CollectingOfficer::normalizeName((string) $name))
            ->all();

        $out = [];

        foreach ($this->referenceCounts() as $name => $total) {
            if (! in_array($name, $known, true)) {
                $out[] = ['name' => $name, 'participants' => $total];
            }
        }

        usort($out, fn (array $a, array $b) => $b['participants'] <=> $a['participants']);

        return $out;
    }

    /**
     * Add an officer.
     *
     * @param  array{name:string,position:string,location:string}  $attributes
     */
    public function create(array $attributes, StaffUser $actor): CollectingOfficer
    {
        $this->assertHrd($actor);

        $attributes = $this->clean($attributes);

        $this->assertNotDuplicate($attributes['name'], $attributes['location']);

        // Every column named explicitly: all three are NOT NULL with no
        // DEFAULT, and Laravel's session runs strict sql_mode even though the
        // server's global mode does not.
        $officer = CollectingOfficer::forceCreate([
            'name'     => $attributes['name'],
            'position' => $attributes['position'],
            'location' => $attributes['location'],
        ]);

        AuditLog::record(
            'COLLECTING_OFFICER_ADDED',
            'collecting_officer',
            $officer->id,
            after: $officer->only(CollectingOfficer::WRITABLE),
            detail: $officer->name . ' — ' . $officer->position . ' (' . $officer->location . ')',
        );

        return $officer;
    }

    /**
     * Edit an officer.
     *
     * @param  array{name:string,position:string,location:string}  $attributes
     * @param  bool  $rewriteReferences  Explicit consent to update the receipts
     *                                   that carry the old name. See the class
     *                                   docblock — never defaulted to true.
     */
    public function update(
        CollectingOfficer $officer,
        array $attributes,
        StaffUser $actor,
        bool $rewriteReferences = false,
    ): CollectingOfficer {
        $this->assertHrd($actor);

        $attributes = $this->clean($attributes);

        $oldName = (string) $officer->name;
        $renaming = CollectingOfficer::normalizeName($oldName)
            !== CollectingOfficer::normalizeName($attributes['name']);

        if ($renaming || $attributes['location'] !== $officer->location) {
            $this->assertNotDuplicate($attributes['name'], $attributes['location'], $officer->id);
        }

        $references = $renaming ? $this->referenceCount($oldName) : 0;
        $stranding = $renaming && $references > 0 && ! $this->anotherRowCarries($oldName, $officer->id);

        if ($stranding && ! $rewriteReferences) {
            throw ValidationException::withMessages([
                'name' => $references . ' participant record(s) name "' . $oldName
                    . '" as their collecting officer, and no other entry carries that name. '
                    . 'Tick "also correct the receipts" to update them all, or add a new entry '
                    . 'instead and leave this one as the historical record.',
            ]);
        }

        $before = $officer->only(CollectingOfficer::WRITABLE);
        $rewritten = 0;

        DB::transaction(function () use (
            $officer, $attributes, $oldName, $renaming, $rewriteReferences, &$rewritten
        ): void {
            $officer->forceFill([
                'name'     => $attributes['name'],
                'position' => $attributes['position'],
                'location' => $attributes['location'],
            ])->save();

            if ($renaming && $rewriteReferences) {
                // Matched the same way the counts are: on UPPER(TRIM()), so a
                // stray trailing space or a lowercase row is corrected too
                // rather than quietly left behind.
                $rewritten = DB::table('participants')
                    ->whereRaw('UPPER(TRIM(collecting_officer)) = ?', [CollectingOfficer::normalizeName($oldName)])
                    ->update(['collecting_officer' => $attributes['name']]);
            }
        });

        AuditLog::recordChange(
            'COLLECTING_OFFICER_EDITED',
            'collecting_officer',
            $officer->id,
            $before,
            $officer->only(CollectingOfficer::WRITABLE),
            'Updated ' . $oldName,
        );

        if ($rewritten > 0) {
            // A separate entry, not a note on the one above: this touched
            // payment history on up to four figures' worth of participant rows
            // and an auditor must be able to find it by its own verb.
            AuditLog::record(
                'COLLECTING_OFFICER_REFS_REWRITTEN',
                'collecting_officer',
                $officer->id,
                before: ['collecting_officer' => $oldName, 'participants' => $rewritten],
                after: ['collecting_officer' => $attributes['name'], 'participants' => $rewritten],
                detail: $rewritten . ' participant record(s) renamed from "' . $oldName
                    . '" to "' . $attributes['name'] . '"',
            );
        }

        return $officer->refresh();
    }

    /**
     * Remove an officer.
     *
     * Refused when the receipts would be stranded — see the class docblock. The
     * snapshot is taken before the delete and logged with it, because there is
     * nothing to join to afterwards.
     */
    public function delete(CollectingOfficer $officer, StaffUser $actor): void
    {
        $this->assertHrd($actor);

        $name = (string) $officer->name;
        $references = $this->referenceCount($name);

        if ($references > 0 && ! $this->anotherRowCarries($name, $officer->id)) {
            throw ValidationException::withMessages([
                'id' => $references . ' participant record(s) name "' . $name
                    . '" as their collecting officer. Deleting this entry would leave those '
                    . 'receipts naming an officer the system can no longer identify, so it is '
                    . 'not allowed. Correct the details instead, or leave the entry in place.',
            ]);
        }

        $snapshot = $officer->getAttributes();
        $id = $officer->id;

        $officer->delete();

        AuditLog::record(
            'COLLECTING_OFFICER_DELETED',
            'collecting_officer',
            $id,
            before: $snapshot,
            detail: $name . ' (' . $officer->location . ')'
                . ($references > 0
                    ? ' — ' . $references . ' participant record(s) keep the name, still held by another entry'
                    : ' — no participant records referenced this name'),
        );
    }

    /** Whether a DIFFERENT row still carries this name, so it keeps resolving. */
    private function anotherRowCarries(string $name, int $exceptId): bool
    {
        return CollectingOfficer::query()
            ->siblingsOfName($name, $exceptId)
            ->exists();
    }

    /**
     * One person may hold several rows — one per field office — but not two for
     * the same office. The table has no unique index to enforce it (adding one
     * means altering a table the legacy app owns), so it is checked here.
     */
    private function assertNotDuplicate(string $name, string $location, ?int $exceptId = null): void
    {
        $exists = CollectingOfficer::query()
            ->siblingsOfName($name, $exceptId)
            ->whereRaw('UPPER(TRIM(location)) = ?', [Office::normalize($location)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => $name . ' is already listed as a collecting officer for '
                    . Office::label($location) . '.',
            ]);
        }
    }

    /**
     * Trim, fold to latin1 and canonicalise the office code.
     *
     * The table is latin1_swedish_ci, so a curly apostrophe or an en dash
     * pasted from Word cannot be stored. Folding here matches
     * RegisterParticipantRequest::foldToLatin1(); characters that survive it
     * and still cannot be stored are rejected by the FormRequest, not silently
     * mangled. Note that genuinely latin1 letters are untouched — one officer
     * is "Henry B. Peliño", and the ñ is both representable and correct.
     *
     * @param  array{name:string,position:string,location:string}  $attributes
     * @return array{name:string,position:string,location:string}
     */
    private function clean(array $attributes): array
    {
        return [
            'name'     => self::foldToLatin1(trim($attributes['name'])),
            'position' => self::foldToLatin1(trim($attributes['position'])),
            'location' => Office::normalize($attributes['location']),
        ];
    }

    public static function foldToLatin1(string $value): string
    {
        return strtr($value, self::LATIN1_FOLD);
    }

    /** Whether every character can be stored in a latin1 column. */
    public static function isLatin1Representable(string $value): bool
    {
        return @iconv('UTF-8', 'ISO-8859-1', $value) !== false;
    }
}
