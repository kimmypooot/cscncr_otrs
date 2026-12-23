<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads the site-wide maintenance flag that both applications share.
 *
 * This is a port of the legacy root MaintenanceMode.php, deliberately reading
 * the SAME `system_settings` rows rather than keeping its own flag. Until this
 * existed, HRD could switch maintenance on in the legacy admin and the legacy
 * site would close while otrs_v2 stayed wide open — participants would keep
 * registering through the new public pages while the office believed OTRS was
 * shut. Two apps on one database need one flag, not two.
 *
 * READ-ONLY on purpose. The management UI is still the legacy
 * admin/hrd/maintenance.php, which keeps working; there is no point in two
 * places to flip the same switch, and a second writer is a second way to get
 * the stored copy out of step. `save()` is deliberately absent — if the toggle
 * is ever ported, it belongs behind the HRD guard with an audit entry, which is
 * a separate piece of work.
 *
 * The semantics below are the legacy class's, not reinterpretations:
 *
 *   - ANY authenticated staff session bypasses the gate. Field offices and HRD
 *     all "retain access" — the legacy docblock is explicit that this is the
 *     confirmed behaviour, taken from admin/login.php, not an assumption.
 *   - It FAILS OPEN. A database error must never be able to take the public
 *     site down on top of whatever already broke the connection. This is the
 *     opposite of the document-intake gate, which fails closed, and the
 *     difference is deliberate: refusing writes when unsure is safe, refusing
 *     to serve a public catalogue when unsure is not.
 *   - Defaults stand in for missing rows, so a half-populated table reads as
 *     "not in maintenance" rather than erroring.
 */
final class MaintenanceMode
{
    /** The rows this gate reads, matching the legacy class exactly. */
    private const SETTING_KEYS = [
        'maintenance_mode',
        'maintenance_title',
        'maintenance_message',
        'maintenance_eta',
    ];

    private const DEFAULT_TITLE = 'System Temporarily Unavailable';

    private const DEFAULT_MESSAGE = 'The Online Training Registration System (OTRS) is currently offline for scheduled maintenance. Our technical team is actively working to restore full service. We apologize for any inconvenience this may cause.';

    /**
     * Per-request cache, so a middleware check and a page's own status read
     * cost one query rather than two. Mirrors the legacy static cache.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $cache = null;

    /**
     * @return array{enabled: bool, title: string, message: string, eta: string, updated_by: ?string, updated_at: ?string}
     */
    public static function settings(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $values = [
            'maintenance_mode'    => '0',
            'maintenance_title'   => self::DEFAULT_TITLE,
            'maintenance_message' => self::DEFAULT_MESSAGE,
            'maintenance_eta'     => '',
        ];

        $updatedBy = null;
        $updatedAt = null;

        try {
            $rows = DB::table('system_settings')
                ->select('setting_key', 'setting_value', 'updated_by', 'updated_at')
                ->whereIn('setting_key', self::SETTING_KEYS)
                ->get();

            foreach ($rows as $row) {
                $values[$row->setting_key] = $row->setting_value ?? '';

                // maintenance_mode is the row that changes when the toggle is
                // flipped, so its author and timestamp are the headline ones.
                if ($row->setting_key === 'maintenance_mode') {
                    $updatedBy = $row->updated_by;
                    $updatedAt = $row->updated_at;
                }
            }
        } catch (Throwable $e) {
            // Fail open, and say so in the log rather than silently.
            report($e);

            return self::$cache = [
                'enabled'    => false,
                'title'      => self::DEFAULT_TITLE,
                'message'    => self::DEFAULT_MESSAGE,
                'eta'        => '',
                'updated_by' => null,
                'updated_at' => null,
            ];
        }

        return self::$cache = [
            // Compared as the string '1', exactly as the legacy does: the
            // column is TEXT, so a loose check would read '0' as true.
            'enabled'    => ($values['maintenance_mode'] ?? '0') === '1',
            'title'      => $values['maintenance_title'] !== '' ? (string) $values['maintenance_title'] : self::DEFAULT_TITLE,
            'message'    => $values['maintenance_message'] !== '' ? (string) $values['maintenance_message'] : self::DEFAULT_MESSAGE,
            'eta'        => (string) ($values['maintenance_eta'] ?? ''),
            'updated_by' => $updatedBy,
            'updated_at' => $updatedAt,
        ];
    }

    public static function isEnabled(): bool
    {
        return self::settings()['enabled'];
    }

    /** Clears the per-request cache. Used by tests, and after any write. */
    public static function flush(): void
    {
        self::$cache = null;
    }
}
