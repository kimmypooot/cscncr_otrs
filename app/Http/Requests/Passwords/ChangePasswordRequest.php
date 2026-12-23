<?php

namespace App\Http\Requests\Passwords;

use App\Rules\StaffPasswordPolicy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A signed-in member of staff changing their own password.
 *
 * Note what is NOT here: Laravel's `current_password` validation rule. The
 * current password is verified in StaffPasswordService instead, because a wrong
 * one has to be AUDITED — repeated failures on this form are the signature of a
 * hijacked session, and a validation rule that simply fails the request leaves
 * no record of that. The rule would also check against the default guard's
 * hasher rather than being explicit about bcrypt.
 */
class ChangePasswordRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password'         => [
                'required',
                'string',
                'confirmed',
                // The username is part of the policy: a password containing it
                // is trivially guessable, and usernames here are not secret.
                new StaffPasswordPolicy((string) $this->user()?->username),
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'current_password' => 'current password',
            'password'         => 'new password',
        ];
    }
}
