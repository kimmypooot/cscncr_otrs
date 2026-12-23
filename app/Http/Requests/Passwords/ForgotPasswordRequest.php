<?php

namespace App\Http\Requests\Passwords;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A locked-out member of staff asking for a reset link.
 *
 * BOTH a username and the registered email address are required, matching
 * admin/forgot_pw.php. Staff sign in by username, so that is what they know;
 * the email is what the link can be delivered to, and requiring both means
 * knowing one half is not enough to aim a reset at an account.
 *
 * Neither field is confirmed back to the requester. Whether the pair matched is
 * never disclosed — see PasswordResetController::email().
 */
class ForgotPasswordRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            // Widths mirror users_cscncr: username varchar(64), email varchar(128).
            'username' => ['required', 'string', 'max:64'],
            'email'    => ['required', 'string', 'email', 'max:128'],
        ];
    }
}
