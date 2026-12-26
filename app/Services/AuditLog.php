<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Application-wide audit trail.
 *
 * Port of the legacy root AuditLog.php, writing to the same `audit_log` table
 * (2,416 rows and counting, shared with the legacy app). Outside the Document
 * Management module this is the only thing that can answer "who changed this,
 * and what did it look like before?".
 *
 * **When adding any privileged action to otrs_v2, record it here.** Payment and
 * status changes, participant deletion and transfer, staff account
 * administration, authentication events, backup generation and download.
 *
 * ---------------------------------------------------------------------------
 * Design rules, all deliberate and all carried over
 * ---------------------------------------------------------------------------
 *
 *  - FAIL-OPEN. Audit logging must never block or break the action it records.
 *    Every failure is swallowed to the application log. A missing audit row is
 *    bad; a failed payment update because the audit table was locked is worse.
 *
 *  - OUTSIDE THE CALLER'S TRANSACTION. The write uses an unmanaged connection
 *    so a caller's rollback cannot erase it. If an action was attempted and
 *    then rolled back, that attempt is still worth knowing about. This is the
 *    reason the legacy class opened its own PDO handle, and the reason this one
 *    does not simply call DB::table(...)->insert() on the default connection.
 *
 *  - NEVER LOGS SECRETS. Passwords (raw or hashed), tokens and CSRF values are
 *    stripped from snapshots at every nesting level. The intent is a forensic
 *    record, not a second copy of the credential store.
 *
 *  - entity_type/entity_id are loose strings, NOT foreign keys, so a row
 *    outlives its subject. The audit entry for a deleted participant is
 *    precisely the one you need, so it must not be removed with them.
 */
final class AuditLog
{
    /** Keys whose values are never written, at any nesting level. */
    private const REDACTED_KEYS = [
        'password', 'passwd', 'pwd', 'new_password', 'newpassword',
        'current_password', 'currentpassword', 'confirm_password',
        'confirmpassword', 'password_hash', 'token', 'token_hash',
        'raw_token', 'csrf_token', 'verification_token', 'api_key', 'secret',
    ];

    /** TEXT column: stay well inside 65,535 bytes. */
    private const MAX_JSON_BYTES = 60000;

    /**
     * Record one audited action.
     *
     * @param  string  $action  Stable verb, e.g. 'LOGIN_FAILED',
     *                          'PAYMENT_STATUS_CHANGED', 'PARTICIPANT_DELETED'.
     * @param  string|null  $entityType  'participant', 'user', 'training', …
     * @param  array<string,mixed>|null  $before  State before the change.
     * @param  array<string,mixed>|null  $after  State after the change.
     * @param  string|null  $actor  Defaults to the signed-in user.
     */
    public static function record(
        string $action,
        ?string $entityType = null,
        int|string|null $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $detail = null,
        ?string $actor = null,
    ): void {
        $row = [
            'action'      => mb_substr($action, 0, 40),
            'entity_type' => $entityType !== null ? mb_substr($entityType, 0, 40) : null,
            'entity_id'   => $entityId !== null ? mb_substr((string) $entityId, 0, 64) : null,
            'actor'       => mb_substr($actor ?? self::currentActor(), 0, 64),
            'actor_role'  => self::currentActorRole(),
            'detail'      => $detail !== null ? mb_substr($detail, 0, 500) : null,
            'before_json' => self::encode($before),
            'after_json'  => self::encode($after),
            'ip_address'  => self::clientIp(),
            'user_agent'  => mb_substr((string) request()->userAgent(), 0, 255),
        ];

        try {
            // unprepared(false)-style isolation: a separate, unmanaged
            // connection instance so an enclosing transaction cannot roll this
            // row back. Falls back to the default connection if that cannot be
            // established, since a logged row on the shared connection still
            // beats no row at all.
            self::connection()->table('audit_log')->insert($row);
        } catch (Throwable $e) {
            // Fail open, but leave a trace somewhere rather than losing the
            // event entirely.
            Log::error('[AuditLog] could not write audit row', [
                'action' => $row['action'],
                'entity' => $row['entity_type'] . '#' . $row['entity_id'],
                'actor'  => $row['actor'],
                'error'  => $e->getMessage(),
            ]);
        }
    }

    /**
     * The common "one record changed" case: logs only the fields that actually
     * differ, so the trail stays readable instead of storing a full row twice
     * for a one-field edit.
     *
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    public static function recordChange(
        string $action,
        string $entityType,
        int|string|null $entityId,
        array $before,
        array $after,
        ?string $detail = null,
    ): void {
        $changedBefore = [];
        $changedAfter = [];

        foreach ($after as $key => $newValue) {
            $oldValue = $before[$key] ?? null;

            // String comparison on purpose: these values arrive as strings from
            // both the database and request input, so 5 and "5" are not a real
            // change and should not create an entry.
            if ((string) $oldValue !== (string) $newValue) {
                $changedBefore[$key] = $oldValue;
                $changedAfter[$key] = $newValue;
            }
        }

        if ($changedAfter === []) {
            return;
        }

        self::record(
            $action,
            $entityType,
            $entityId,
            $changedBefore,
            $changedAfter,
            $detail ?? 'Changed: ' . implode(', ', array_keys($changedAfter)),
        );
    }

    /**
     * How far the database's clock is ahead of UTC, in minutes.
     *
     * `created_at` is filled in by the database, in its own time zone: Manila
     * on some servers, UTC on others. Rounded, as the two clocks differ by seconds.
     */
    public static function clockOffset(): int
    {
        $now = CarbonImmutable::parse(DB::selectOne('SELECT CURRENT_TIMESTAMP as t')->t, 'UTC');

        return (int) (round(CarbonImmutable::now('UTC')->diffInMinutes($now) / 15) * 15);
    }

    /**
     * A connection the caller's transaction cannot reach.
     *
     * Laravel reuses one PDO handle per named connection, so writing through
     * the default connection inside a caller's transaction would enlist the
     * audit row in it and lose the row on rollback. Resolving a distinct,
     * identically-configured connection keeps the row committed even when the
     * surrounding work is rolled back — which is the whole point: an action
     * that was attempted and then rolled back is still worth knowing about.
     *
     * EXCEPT on in-memory SQLite, where a second connection is not another
     * handle on the same database but an entirely separate, empty one. Writing
     * there would mean every audit row silently vanishing — and because this
     * class fails open, nothing would report it. So the test driver
     * deliberately shares the caller's connection, and the rollback-survival
     * property is only genuinely exercised against MySQL.
     */
    private static function connection(): Connection
    {
        $default = (string) config('database.default');

        if (self::isInMemorySqlite($default)) {
            return DB::connection($default);
        }

        try {
            $name = $default . '::audit';

            if (config('database.connections.' . $name) === null) {
                config(['database.connections.' . $name => config('database.connections.' . $default)]);
            }

            return DB::connection($name);
        } catch (Throwable) {
            // A dedicated handle is an improvement, not a precondition. If one
            // cannot be opened, a row on the shared connection beats no row.
            return DB::connection($default);
        }
    }

    private static function isInMemorySqlite(string $connection): bool
    {
        $config = config('database.connections.' . $connection, []);

        return ($config['driver'] ?? null) === 'sqlite'
            && in_array($config['database'] ?? null, [':memory:', ''], true);
    }

    private static function currentActor(): string
    {
        $user = request()->user();

        if ($user === null) {
            return 'anonymous';
        }

        return (string) ($user->username ?? $user->email ?? 'unknown');
    }

    /** "admin/hrd", "user/doh" — matching the legacy role/type pairing. */
    private static function currentActorRole(): ?string
    {
        $user = request()->user();

        if ($user === null || ($user->role ?? null) === null) {
            return null;
        }

        return mb_substr(trim($user->role . '/' . ($user->type ?? '')), 0, 40);
    }

    private static function clientIp(): ?string
    {
        $ip = request()->ip();

        return $ip !== null ? mb_substr($ip, 0, 45) : null;
    }

    /** @param  array<string,mixed>|null  $data */
    private static function encode(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }

        $json = json_encode(
            self::redact($data),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false) {
            return null;
        }

        return mb_strlen($json, '8bit') > self::MAX_JSON_BYTES
            ? mb_substr($json, 0, self::MAX_JSON_BYTES) . '…[truncated]'
            : $json;
    }

    /**
     * Strips credential-ish values at every nesting level.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private static function redact(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $out[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $out[$key] = self::redact($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
