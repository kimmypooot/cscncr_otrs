<?php

namespace App\Concerns;

use App\Rules\StaffPasswordPolicy;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Shared password rules.
 *
 * These route through StaffPasswordPolicy, which is the ONE policy in this
 * application: 12 characters, must not contain the username, and rejects an
 * obvious-passwords list. That policy exists because the legacy
 * reset_password.php once required 8 characters and change_pw.php required
 * nothing at all, so a one-character password was settable.
 *
 * This trait is reached by starter-kit code that is currently unreachable
 * (Fortify's registration and password-reset features are both off). It used
 * Password::default() — 8 characters — which would have become live the moment
 * anyone re-enabled a feature. Pointing it here means that cannot happen
 * quietly.
 */
trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, ValidationRule|ValidationRule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', new StaffPasswordPolicy(), 'confirmed'];
    }

    /**
     * Get the validation rules used to validate the current password.
     *
     * @return array<int, ValidationRule|ValidationRule|array<mixed>|string>
     */
    protected function currentPasswordRules(): array
    {
        return ['required', 'string', 'current_password'];
    }
}
