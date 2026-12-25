<?php

namespace App\Http\Requests\Passwords;

use App\Models\StaffUser;
use App\Rules\StaffPasswordPolicy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** HRD setting a new password on a field-office account. */
class SetOfficePasswordRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        $office = $this->route('staff');

        return [
            'password' => [
                'required',
                'string',
                'confirmed',
                // The OFFICE's username, not the signed-in HRD account's.
                new StaffPasswordPolicy($office instanceof StaffUser ? $office->username : ''),
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['password' => 'new password'];
    }
}
