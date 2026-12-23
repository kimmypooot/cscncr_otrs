<?php

namespace App\Http\Requests;

use App\Models\HrdCalendarEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrdCalendarEventRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title'      => ['required', 'string', 'max:255'],
            'start'      => ['required', 'date_format:Y-m-d\TH:i'],
            'end'        => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:start'],
            'color'      => ['required', Rule::in(HrdCalendarEvent::TYPES)],
            // Read on create only; an edit changes the one entry.
            'recurrence' => ['nullable', Rule::in(array_keys(HrdCalendarEvent::RECURRENCES))],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['color' => 'type of activity'];
    }
}
