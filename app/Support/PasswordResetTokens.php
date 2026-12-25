<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * One-time password-reset tokens, stored in the legacy `password_resets` table.
 *
 * ---------------------------------------------------------------------------
 * Why the legacy table and not Laravel's `password_reset_tokens`
 * ---------------------------------------------------------------------------
 *
 * No new table is introduced, and no legacy table is altered — this reads and
 * writes the existing `password_resets` rows exactly as admin/forgot_pw.php and
 * admin/reset_password.php already do. Three reasons:
 *
 *  1. A reset is an account-wide event. If otrs_v2 kept its own token store,
 *     issuing a link here would not invalidate an outstanding link issued by
 *     the legacy app, and vice versa — two live links to the same account, each
 *     app believing it had revoked the other's. Sharing the table means
 *     "invalidate every outstanding link for this user" means it everywhere.
 *  2. Laravel's `password_reset_tokens` is keyed on the EMAIL column, with
 *     email as its primary key. Staff here are identified by username; two
 *     accounts could legitimately share a mailbox, and the table could not
 *     represent that.
 *  3. The legacy table already stores only a SHA-256 hash of the token, which
 *     is the pattern the rest of this codebase uses (`hrd_documents.token_hash`,
 *     `exclusive_registrations.token_hash`). The raw token exists only in the
 *     email.
 *
 * The expiry comparison is done in PHP rather than with SQL's UTC_TIMESTAMP(),
 * which the legacy query uses: that function does not exist on SQLite, and the
 * comparison has to behave identically under test. `expires_at` is written and
 * read as UTC for the same reason the legacy code does so explicitly — PHP's
 * default timezone on this host is not guaranteed to match the database
 * server's, and anchoring both sides to UTC removes the mismatch rather than
 * depending on whatever each side resolves to.
 */
final class PasswordResetTokens
{
    /** How long an emailed link stays usable. Matches admin/forgot_pw.php. */
    public const TTL_MINUTES = 30;

    private const TABLE = 'password_resets';

    /**
     * Issue a fresh single-use token for an account, revoking any outstanding
     * ones first, so only the most recently requested link is ever live.
     *
     * @return string The RAW token. It is never stored, never logged, and only
     *                ever leaves this process inside the email body.
     */
    public function issue(int $userId, ?string $ip = null): string
    {
        $this->revokeOutstanding($userId);

        $rawToken = bin2hex(random_bytes(32));

        DB::table(self::TABLE)->insert([
            'user_id'      => $userId,
            'token_hash'   => self::hash($rawToken),
            'expires_at'   => CarbonImmutable::now('UTC')
                ->addMinutes(self::TTL_MINUTES)
                ->format('Y-m-d H:i:s'),
            'requested_ip' => $ip !== null ? mb_substr($ip, 0, 45) : null,
            'created_at'   => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return $rawToken;
    }

    /**
     * Resolve a raw token to its unused, unexpired row.
     *
     * The ONLY lookup path in: by token hash. There is no path that takes a
     * user id or an email, so there is nothing to enumerate.
     *
     * @return (stdClass&object{id: int, user_id: int, expires_at: string})|null
     */
    public function find(string $rawToken): ?stdClass
    {
        if ($rawToken === '') {
            return null;
        }

        /** @var (stdClass&object{id: int, user_id: int, expires_at: string})|null $row */
        $row = DB::table(self::TABLE)
            ->where('token_hash', self::hash($rawToken))
            ->whereNull('used_at')
            ->first(['id', 'user_id', 'expires_at']);

        if ($row === null) {
            return null;
        }

        if (CarbonImmutable::parse($row->expires_at, 'UTC')->isPast()) {
            return null;
        }

        return $row;
    }

    /**
     * Mark every outstanding token for this account as used.
     *
     * Called once the password has actually changed: a new password makes every
     * other outstanding link moot, and leaving them live would be an
     * unnecessary open door.
     */
    public function consumeAllFor(int $userId): void
    {
        DB::table(self::TABLE)
            ->where('user_id', $userId)
            ->whereNull('used_at')
            ->update(['used_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s')]);
    }

    /** Discard outstanding requests without marking them used. */
    private function revokeOutstanding(int $userId): void
    {
        DB::table(self::TABLE)
            ->where('user_id', $userId)
            ->whereNull('used_at')
            ->delete();
    }

    /**
     * SHA-256, matching the legacy hash('sha256', $rawToken) exactly so a token
     * issued by either application resolves in the other.
     *
     * A password hash (bcrypt) would be wrong here: the token is already 256
     * bits of entropy, so there is nothing to slow an attacker down about, and
     * a salted hash could not be looked up by equality.
     */
    public static function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
