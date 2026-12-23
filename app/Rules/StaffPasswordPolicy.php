<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The ONE password policy for staff accounts.
 *
 * A line-for-line port of Security::validatePasswordPolicy() in the legacy app
 * (../Security.php). The two applications write to the same `users_cscncr`
 * rows, so a password acceptable to one and refused by the other would mean
 * the weaker of the two defines actual security.
 *
 * ---------------------------------------------------------------------------
 * Why this is not Laravel's Password::default()
 * ---------------------------------------------------------------------------
 *
 * Laravel's default is 8 characters, which is exactly the hole this policy was
 * written to close. The legacy app had two paths that set a password and they
 * disagreed: admin/reset_password.php required 8 characters while
 * admin/hrd/change_pw.php required nothing at all, so a one-character password
 * was settable through the change-password form. Both were pointed at a single
 * shared policy, and this class is the third caller of that same policy.
 *
 * Length-first, following NIST SP 800-63B: a longer passphrase beats
 * character-class rules, which mostly produce "Password1!". There is no breach
 * list available offline on this host, which is why the minimum is 12 and not
 * 8, and why the "obvious passwords" list below exists as a guard rail.
 *
 * The messages are kept identical to the legacy ones so staff see the same
 * wording in either application.
 *
 * Only ever applies to a NEWLY SET password. The 25 existing accounts are
 * unaffected until their next change — several of them would fail this policy.
 */
final class StaffPasswordPolicy implements ValidationRule
{
    /** Minimum length for a newly-set staff password. Matches Security::PASSWORD_MIN_LENGTH. */
    public const MIN_LENGTH = 12;

    /**
     * Deliberately a short list of what people actually pick here, not a
     * dictionary — this is a guard rail, not a substitute for a breach check.
     * Kept byte-identical to the legacy list.
     *
     * @var list<string>
     */
    public const OBVIOUS = [
        'password', 'password123', 'passw0rd', '123456', '12345678',
        '123456789', '1234567890', 'qwerty', 'qwerty123', 'iloveyou',
        'admin', 'administrator', 'welcome', 'letmein', 'changeme',
        'cscncr', 'cscncr123', 'otrs', 'otrs1234', 'csc12345',
    ];

    /**
     * @param  string|null  $username  The account the password is being set
     *                                 for. Usernames here are not secret, so a
     *                                 password containing one is trivially
     *                                 guessable by anyone who can see it.
     */
    public function __construct(private readonly ?string $username = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $reason = self::reject(is_string($value) ? $value : '', $this->username);

        if ($reason !== null) {
            $fail($reason);
        }
    }

    /**
     * The policy itself, callable without a validator.
     *
     * Returns null if the password is acceptable, or the human-readable reason
     * it is not — the same contract, and the same return values, as
     * Security::validatePasswordPolicy(). Kept as a static so the policy can be
     * asserted directly against the legacy implementation.
     */
    public static function reject(string $password, ?string $username = null): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'Password must be at least ' . self::MIN_LENGTH . ' characters long.';
        }

        if (trim($password) === '') {
            return 'Password cannot be blank.';
        }

        // Three characters is the legacy threshold: shorter than that and the
        // substring test starts rejecting ordinary passphrases by coincidence.
        if ($username !== null && $username !== '' && mb_strlen($username) >= 3
            && str_contains(mb_strtolower($password), mb_strtolower($username))) {
            return 'Password must not contain your username.';
        }

        $lower = mb_strtolower($password);

        foreach (self::OBVIOUS as $bad) {
            if ($lower === $bad || $lower === $bad . '1' || $lower === $bad . '!') {
                return 'That password is too common. Please choose something less predictable.';
            }
        }

        return null;
    }
}
