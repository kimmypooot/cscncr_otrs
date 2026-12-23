<?php

namespace App\Http\Requests\Passwords;

use App\Models\StaffUser;
use App\Rules\StaffPasswordPolicy;
use App\Support\PasswordResetTokens;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Setting a new password from an emailed reset link.
 *
 * This request resolves the token itself, which is unusual for a FormRequest
 * and is done for one reason: the password policy needs the username of the
 * account being reset, and the token is the only thing that identifies it. The
 * resolved account is memoised and handed to the controller rather than looked
 * up twice.
 *
 * An unresolvable token yields a null username, so the policy still applies —
 * just without its "must not contain your username" clause — and the controller
 * rejects the token afterwards. Validation must not become the thing that
 * reports a token as bad, because the policy messages are specific and the
 * token message deliberately is not.
 */
class ResetPasswordRequest extends FormRequest
{
    private bool $resolved = false;

    private ?StaffUser $staff = null;

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            // 32 random bytes, hex-encoded. Constrained to shape here as well
            // as on the route so a malformed token is never hashed or looked up.
            'token'    => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'password' => [
                'required',
                'string',
                'confirmed',
                new StaffPasswordPolicy($this->resolvedStaff()?->username),
            ],
        ];
    }

    /** The account this token belongs to, or null if it is unusable. */
    public function resolvedStaff(): ?StaffUser
    {
        if ($this->resolved) {
            return $this->staff;
        }

        $this->resolved = true;

        $token = $this->input('token');

        if (! is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $row = app(PasswordResetTokens::class)->find($token);

        if ($row === null) {
            return null;
        }

        return $this->staff = StaffUser::query()->find($row->user_id);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['password' => 'new password'];
    }
}
