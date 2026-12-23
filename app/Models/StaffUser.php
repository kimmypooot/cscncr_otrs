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
 * THIS BRIDGE IS DELIBERATELY READ-ONLY
 * ---------------------------------------------------------------------------
 *
 * otrs_v2 verifies a password here and reads name/role/type. It never writes.
 * That is a constraint, not an oversight:
 *
 *  - The table has no `remember_token`, no `email_verified_at`, no
 *    `two_factor_*` columns and no timestamps, so the Fortify features that
 *    depend on them are switched off in config/fortify.php rather than being
 *    papered over with new columns on a table the legacy app owns.
 *  - Password changes stay in the legacy app, which already enforces
 *    Security::validatePasswordPolicy() (12 chars, not the username, no
 *    obvious passwords) and writes an AuditLog entry. A second write path here
 *    would be a weaker one, and "who changed this password" would stop having
 *    a single answer.
 *
 * If a write path is ever wanted, port the policy and the audit entry with it.
 *
 * Authentication is by USERNAME, not email — matching the legacy login form.
 * See config/fortify.php's 'username' key.
 */
class StaffUser extends Authenticatable
{
    protected $table = 'users_cscncr';

    /** The legacy table has no created_at/updated_at. */
    public $timestamps = false;

    /**
     * No $fillable. Nothing in otrs_v2 creates or updates a staff account, and
     * mass assignment into a credentials table should not be one forgotten rule
     * away from being possible.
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
