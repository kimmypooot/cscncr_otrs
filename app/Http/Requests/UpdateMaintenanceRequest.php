<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Limits match the legacy update_maintenance.php. */
class UpdateMaintenanceRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'title'   => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'eta'     => ['nullable', 'string', 'max:100'],
        ];
    }
}
