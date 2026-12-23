/**
 * A member of staff, from the legacy `users_cscncr` table.
 *
 * Not the starter kit's User: there is no registration, no email verification
 * and no profile editing in this application, because the row belongs to the
 * legacy app and otrs_v2 only reads it. See app/Models/StaffUser.php.
 */
export type User = {
    id: number;
    name: string;
    /** The sign-in identifier. Staff log in with this, never with an email. */
    username: string;
    email: string;
    /** The office code: 'HRD', 'DOH', 'MANILA', … See app/Support/Office.php. */
    type: string;
    /** 'admin' or 'user'. Only role=admin AND type=hrd reaches the documents. */
    role: string;
    fo_rsu: string;
    password_changed_at: string | null;
    /**
     * Never populated — `users_cscncr` has no avatar column, so the UI shows
     * the CSC logo instead. Kept so the shared avatar components typecheck.
     */
    avatar?: string;
    [key: string]: unknown;
};

export type Flash = {
    /** Set by a controller's ->with('status', ...) after a write. */
    status: string | null;
};

export type Auth = {
    user: User;
    /**
     * Whether this account may reach the Document module.
     *
     * Drives nav visibility only. The real gate is the 'hrd' middleware on the
     * routes themselves — hiding a link is not a permission check.
     */
    isHrdAdmin: boolean;
    /** Signed in to a participant account. For display only. */
    participant: { name: string; email: string } | null;
};

/* @chisel-passkeys */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

/* @chisel-2fa */
export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
/* @end-chisel-2fa */
