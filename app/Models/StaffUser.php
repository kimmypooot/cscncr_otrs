<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A member of CSC NCR staff, authenticated against the legacy `users_cscncr`
 * table.
 *
 * otrs_v2 has its own empty `users` table from the starter kit, but the 25 real
 * accounts live here and the legacy admin signs people in against this table
 * today. Standing up a second set of credentials would mean two places to
 * revoke an account from, so this is the single source of truth for both apps.
 *
 * ---------------------------------------------------------------------------
 * WRITES: PASSWORDS ONLY, AND ONLY THROUGH StaffPasswordService
 * ---------------------------------------------------------------------------
 *
 * This bridge was read-only until the project owner authorised otrs_v2 to set
 * passwords. The grant is narrow and the reasoning behind the original rule
 * still holds for everything it does not cover, so both are recorded here.
 *
 * PERMITTED, and only via App\Support\StaffPasswordService, which is the single
 * write path:
 *
 *   password             bcrypt, so the legacy password_verify() still accepts
 *                        it (config/hashing.php pins the driver)
 *   password_changed_at  the epoch the legacy Security::enforcePasswordEpoch()
 *                        reads to expire other open sessions
 *
 * Both writes go through App\Rules\StaffPasswordPolicy — the port of
 * Security::validatePasswordPolicy() (12 chars, not the username, no obvious
 * passwords) — and both record an AuditLog entry, so "who changed this
 * password" still has a single answer across the two applications.
 *
 * STILL FORBIDDEN, and tested for in StaffAuthTest:
 *
 *  - Creating an account. Staff accounts are provisioned by HRD; self-service
 *    registration would let anyone on the internet create a staff login.
 *  - Deleting an account. DELETE settings/profile is gone.
 *  - Rewriting name, username, email, fo_rsu, type or role. PATCH
 *    settings/profile is gone. Those stay with the legacy admin.
 *  - Anything needing a column the table does not have — there is no
 *    `remember_token`, no `email_verified_at` and no `two_factor_*`, so the
 *    Fortify features that depend on them stay switched off in
 *    config/fortify.php rather than being papered over with new columns on a
 *    table the legacy app owns.
 *
 * Nothing here is mass-assignable, so no future attribute set anywhere can ride
 * along into the credentials table; the permitted write names its two columns
 * explicitly. See also config/hashing.php, where 'rehash_on_login' is disabled
 * because the framework's default made a successful LOGIN a write to this row.
 *
 * Authentication is by USERNAME, not email — matching the legacy login form.
 * See config/fortify.php's 'username' key.
 *
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string $password
 * @property string|null $password_changed_at
 * @property string $email
 * @property string $fo_rsu
 * @property string $type
 * @property string $role
 */
class StaffUser extends Authenticatable
{
    protected $table = 'users_cscncr';

    /** The legacy table has no created_at/updated_at. */
    public $timestamps = false;

    /**
     * No $fillable, deliberately — not even for `password`.
     *
     * The one sanctioned write (App\Support\StaffPasswordService) is a
     * query-builder UPDATE naming its two columns, so it does not need mass
     * assignment, and mass assignment into a credentials table should not be one
     * forgotten rule away from being possible.
     */
    protected $guarded = ['*'];

    protected $hidden = ['password'];

    /** HRD administrators, who reach the Document module. */
    public const ROLE_ADMIN = 'admin';

    public const TYPE_HRD = 'hrd';

    /**
     * Disable "remember me" outright.
     *
     * The column does not exist, and Laravel writes the token to the user's row
     * when the box is ticked — which would both fail and violate the read-only
     * rule above. Returning null makes the framework skip it entirely; the
     * login form does not offer the option either.
     */
    public function getRememberTokenName(): ?string
    {
        return null;
    }

    /**
     * Whether this account is an HRD administrator.
     *
     * Matches the legacy guard, which compares case-insensitively — see
     * admin/index.php and admin/hrd/index.php, whose mutual redirects depend on
     * agreeing about this.
     */
    public function isHrdAdmin(): bool
    {
        return strcasecmp((string) $this->role, self::ROLE_ADMIN) === 0
            && strcasecmp((string) $this->type, self::TYPE_HRD) === 0;
    }

    /** The CSC field office this account belongs to, e.g. "DOH", uppercased. */
    public function officeCode(): string
    {
        return strtoupper((string) $this->type);
    }

    /**
     * The display name shown in the sidebar. The legacy `name` column already
     * holds a full office label such as "CSC NCR - Human Resource Division".
     */
    public function displayName(): string
    {
        return (string) ($this->name ?: $this->username);
    }
}
