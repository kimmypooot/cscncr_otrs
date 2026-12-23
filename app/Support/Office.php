<?php

namespace App\Support;

/**
 * The CSC field offices — the tenant boundary of this application.
 *
 * Every staff account belongs to exactly one office (`users_cscncr.type`), and
 * every participant records the office handling their registration
 * (`participants.location`). A field-office account must only ever see its own
 * office's participants; HRD sees everything.
 *
 * ---------------------------------------------------------------------------
 * Why this is a closed list and not a free string
 * ---------------------------------------------------------------------------
 *
 * The legacy `$allowedLocations` whitelist in admin/index.php exists because
 * `$_GET['location']` was once trusted directly — an open-redirect vector that
 * has already been patched once. Anything compared against a request value goes
 * through isAllowed() here. **When the office opens a new field office, add its
 * code to CODES and its label to LABELS.**
 *
 * ---------------------------------------------------------------------------
 * Case: the thing that will bite you
 * ---------------------------------------------------------------------------
 *
 * `participants.location` is almost entirely uppercase, with one exception:
 * 84 rows store "HRep" rather than "HREP". The legacy app gets away with
 * comparing them because the column is latin1_swedish_ci, which is
 * case-insensitive — so `WHERE location = 'HREP'` quietly matches "HRep".
 *
 * That is a collation accident, not a guarantee. SQLite (which the test suite
 * uses) compares case-sensitively, and any future column migration to a binary
 * or _bin collation would silently drop those 84 rows out of House of
 * Representatives' view. So normalisation here is explicit: codes are canonical
 * uppercase, and queries compare UPPER(location) rather than relying on how the
 * column happens to be collated.
 *
 * Note also that 413 participant rows have an EMPTY location. They belong to no
 * office and are therefore invisible to every field-office scope — only HRD,
 * which sees everything, can reach them.
 */
final class Office
{
    /**
     * Canonical office codes, uppercase.
     *
     * Mirrors the legacy $allowedLocations whitelist exactly.
     */
    public const CODES = [
        'HRD', 'HQ', 'CCG', 'DOH', 'MANILA', 'OP', 'DOST', 'PNP', 'DBP',
        'GSIS', 'MAKATI', 'NIA', 'UP', 'TESDA', 'PCC', 'BFP', 'DILG',
        'DENR', 'DA', 'BSP', 'DPWH', 'HREP', 'BIR', 'COA', 'DND',
    ];

    /**
     * The office that sees everything.
     *
     * Confusingly, HRD is both the division that administers the system and a
     * `location` value in its own right — its 9,565 participant rows are the
     * "Outside CSC NCR/Others" intake, not a field office. Visibility is
     * decided by the account's ROLE (StaffUser::isHrdAdmin), not by this code.
     */
    public const HRD = 'HRD';

    /** Display titles, from the legacy $titleMap. */
    public const LABELS = [
        'HRD'    => 'Outside CSC NCR/Others',
        'HQ'     => 'CSC RO-Headquarters',
        'CCG'    => 'CSC FO-Caloocan City Government (CCG)',
        'DOH'    => 'CSC FO-Department of Health (DOH)',
        'MANILA' => 'CSC FO-Manila',
        'OP'     => 'CSC FO-Office of the President (OP)',
        'DOST'   => 'CSC FO-Department of Science and Technology (DOST)',
        'PNP'    => 'CSC FO-Philippine National Police (PNP)',
        'DBP'    => 'CSC FO-Development Bank of the Philippines (DBP)',
        'GSIS'   => 'CSC FO-Government Service Issuance System (GSIS)',
        'MAKATI' => 'CSC FO-Makati',
        'NIA'    => 'CSC FO-National Irrigation Administration',
        'UP'     => 'CSC FO-University of the Philippines',
        'TESDA'  => 'CSC FO-Technical Education and Skills Development Authority (TESDA)',
        'PCC'    => 'CSC FO-Parañaque City College (PCC)',
        'BFP'    => 'CSC FO-Bureau of Fire Protection (BFP)',
        'DILG'   => 'CSC FO-Department of Interior and Local Government (DILG)',
        'DENR'   => 'CSC FO-Department of Environment and Natural Resources (DENR)',
        'DA'     => 'CSC FO-Department of Agriculture (DA)',
        'BSP'    => 'CSC FO-Bangko Sentral ng Pilipinas (BSP)',
        'DPWH'   => 'CSC FO-Department of Public Works and Highways (DPWH)',
        'HREP'   => 'CSC FO-House of Representatives (HRep)',
        'BIR'    => 'CSC FO-Bureau of Internal Revenue (BIR)',
        'COA'    => 'CSC FO-Commission on Audit (COA)',
        'DND'    => 'CSC FO-Department of Defense (DND)',
    ];

    /** Canonical form of a code from any source: trimmed and uppercased. */
    public static function normalize(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /**
     * Whether a code is a known office.
     *
     * Everything derived from request input must pass through here before use.
     */
    public static function isAllowed(?string $code): bool
    {
        return in_array(self::normalize($code), self::CODES, true);
    }

    /** Display title, falling back to the bare code for an unknown office. */
    public static function label(?string $code): string
    {
        $code = self::normalize($code);

        return self::LABELS[$code] ?? ($code !== '' ? $code : 'Unassigned');
    }

    /** @return array<int,array{code:string,label:string}> Codes with labels, for a dropdown. */
    public static function options(): array
    {
        return array_map(
            static fn (string $code): array => ['code' => $code, 'label' => self::LABELS[$code] ?? $code],
            self::CODES,
        );
    }
}
