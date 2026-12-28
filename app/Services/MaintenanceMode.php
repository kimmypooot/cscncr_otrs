<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\PublicCache;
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
 * Written from either app: the legacy admin/hrd/maintenance.php, or save()
 * below via SiteMaintenanceController (HRD-only, audited).
 *
 * THE STORED COPY IS HTML-ENCODED. The legacy runs it through
 * Security::sanitize() on the way in and echoes it RAW on its public page. So
 * save() has to encode too — a plain string written here would be stored XSS
 * over there — and settings() decodes, because Blade and Vue escape for
 * themselves and would otherwise show "We&#039;ll be back".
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
     * @var array{enabled: bool, title: string, message: string, eta: string, updated_by: ?string, updated_at: ?string}|null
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
                $values[$row->setting_key] = html_entity_decode($row->setting_value ?? '', ENT_QUOTES, 'UTF-8');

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

    /**
     * The same, up to about a minute old: for pages that need the database for nothing else.
     *
     * @return array{enabled: bool, title: string, message: string, eta: string, updated_by: ?string, updated_at: ?string}
     */
    public static function recent(): array
    {
        return PublicCache::remember('maintenance', self::settings(...));
    }

    public static function isEnabled(): bool
    {
        return self::settings()['enabled'];
    }

    /**
     * Write all four rows. Blank title or message falls back to the default on
     * read, as it does in the legacy.
     */
    public static function save(bool $enabled, string $title, string $message, string $eta, string $updatedBy): void
    {
        // Security::sanitize(), exactly.
        $encode = fn (string $text): string => htmlspecialchars(strip_tags(trim($text)), ENT_QUOTES, 'UTF-8');

        $rows = [];

        foreach ([
            'maintenance_mode'    => $enabled ? '1' : '0',
            'maintenance_title'   => $encode($title),
            'maintenance_message' => $encode($message),
            'maintenance_eta'     => $encode($eta),
        ] as $key => $value) {
            $rows[] = [
                'setting_key'   => $key,
                'setting_value' => $value,
                'updated_by'    => mb_substr($updatedBy, 0, 64),
                'updated_at'    => now()->format('Y-m-d H:i:s'),
            ];
        }

        // One statement, so the switch and its copy cannot be saved separately.
        DB::table('system_settings')->upsert($rows, ['setting_key'], ['setting_value', 'updated_by', 'updated_at']);

        self::flush();
    }

    /** Clears both copies. Used by tests, and after any write. */
    public static function flush(): void
    {
        self::$cache = null;
        PublicCache::forget('maintenance');
    }
}
