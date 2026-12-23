<?php

namespace App\Support;

use App\Models\StaffUser;
use App\Services\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The ONLY write path from otrs_v2 into `users_cscncr`.
 *
 * ---------------------------------------------------------------------------
 * The scope of the grant
 * ---------------------------------------------------------------------------
 *
 * The project owner authorised otrs_v2 to write to the legacy credentials
 * table FOR PASSWORDS ONLY. Two columns, and no others:
 *
 *   password             the bcrypt hash
 *   password_changed_at  the session epoch the legacy app reads (see below)
 *
 * Everything else on that row — name, username, email, fo_rsu, type, role — is
 * still the legacy admin's to change, and self-service registration and account
 * deletion remain disabled outright (config/fortify.php, routes/settings.php).
 *
 * The write is a query-builder UPDATE naming those two columns explicitly, not
 * an Eloquent save(). StaffUser is fully guarded and its $guarded = ['*'] is
 * deliberate; naming the columns here means no future attribute set anywhere
 * else can ride along into the credentials table.
 *
 * ---------------------------------------------------------------------------
 * bcrypt, not argon2
 * ---------------------------------------------------------------------------
 *
 * All 25 live hashes are bcrypt ($2y$, 60 chars) because the legacy app writes
 * password_hash($pw, PASSWORD_DEFAULT) and reads them with password_verify().
 * Both applications authenticate the same rows, so a hash written here must
 * still verify there. The driver is pinned in config/hashing.php AND requested
 * explicitly below — belt and braces, because the failure mode is silent until
 * a member of staff finds they can no longer sign in to the legacy admin.
 *
 * ---------------------------------------------------------------------------
 * password_changed_at is load-bearing
 * ---------------------------------------------------------------------------
 *
 * The legacy Security::enforcePasswordEpoch() compares this column against the
 * `pw_epoch` stored in each legacy session and forces a re-login when they
 * disagree. Stamping it is what logs out any OTHER session already open on the
 * account — including an attacker's, which is the point. Not stamping it would
 * leave a compromised legacy session alive straight through a legitimate reset.
 */
final class StaffPasswordService
{
    public function __construct(private readonly PasswordResetTokens $tokens)
    {
    }

    /**
     * A signed-in member of staff changing their own password.
     *
     * Returns false if the current password was wrong, having recorded the
     * attempt. The caller turns that into a validation error — the two cases
     * must be indistinguishable in timing and shape from the caller's side.
     */
    public function change(StaffUser $staff, string $currentPassword, string $newPassword): bool
    {
        if (! Hash::check($currentPassword, (string) $staff->password)) {
            // Worth recording: repeated failures here are the signature of
            // someone poking at an already-hijacked session, which is the one
            // thing this form is actually exposed to.
            AuditLog::record(
                'PASSWORD_CHANGE_FAILED',
                'user',
                $staff->id,
                detail: 'Current password incorrect (otrs_v2 self-service change)',
            );

            return false;
        }

        $this->write($staff, $newPassword, 'PASSWORD_CHANGED', 'Self-service password change (otrs_v2)');

        return true;
    }

    /**
     * Complete a reset from an emailed link.
     *
     * The token has already been resolved by the caller; everything that
     * follows happens in one transaction so a password can never be changed
     * while its token stays usable, nor a token be burnt without the password
     * changing. AuditLog writes on its own connection precisely so its record
     * of the attempt survives a rollback here.
     */
    public function resetWithToken(StaffUser $staff, string $newPassword): void
    {
        DB::transaction(function () use ($staff, $newPassword): void {
            $this->write($staff, $newPassword, 'PASSWORD_RESET', 'Password reset via emailed link (otrs_v2)');

            $this->tokens->consumeAllFor((int) $staff->id);
        });
    }

    /**
     * HRD setting a field office's password, without knowing the old one.
     *
     * The audit entry's actor is the signed-in HRD account and its subject is
     * the office. Outstanding reset links die too, as after an emailed reset.
     */
    public function setForOffice(StaffUser $staff, string $newPassword): void
    {
        DB::transaction(function () use ($staff, $newPassword): void {
            $this->write($staff, $newPassword, 'PASSWORD_RESET', 'Set by HRD for ' . $staff->username . ' (otrs_v2)');

            $this->tokens->consumeAllFor((int) $staff->id);
        });
    }

    /**
     * The write itself.
     *
     * @param  string  $action  The audit verb: PASSWORD_CHANGED or PASSWORD_RESET.
     */
    private function write(StaffUser $staff, string $newPassword, string $action, string $detail): void
    {
        $previousEpoch = $staff->password_changed_at;

        // 'Y-m-d H:i:s' in the application timezone, matching the legacy
        // change_pw.php's date('Y-m-d H:i:s'). The column is a plain datetime
        // and enforcePasswordEpoch() compares it as an opaque string against
        // the value it stashed in the session, so only the fact that it changed
        // matters, not which zone it is in.
        $now = now()->format('Y-m-d H:i:s');

        StaffUser::query()
            ->whereKey($staff->getKey())
            ->update([
                'password'            => Hash::driver('bcrypt')->make($newPassword),
                'password_changed_at' => $now,
            ]);

        // The query-builder write bypasses this instance. AuthenticateSession
        // stores the signed-in user's hash after every request, so a stale one
        // here would sign out the very person who just changed their password.
        $staff->refresh();

        // The audit snapshot carries the epoch change and nothing else. The
        // password — raw or hashed — is never passed to AuditLog at all; it
        // redacts a 'password' key anyway, but the right number of copies of a
        // credential outside the credentials table is zero.
        AuditLog::record(
            $action,
            'user',
            $staff->id,
            before: ['password_changed_at' => $previousEpoch],
            after: ['password_changed_at' => $now],
            detail: $detail,
        );
    }
}
