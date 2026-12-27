<?php

namespace App\Http\Requests;

use App\Models\EventPage;
use App\Models\Training;
use App\Services\AttendanceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A special event's page. Every value is shown as plain text, never as HTML. */
class UpdateEventPageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Training $training */
        $training = $this->route('training');

        return [
            // The poster kept as it is: the one shown now, not any address.
            'src'               => ['nullable', 'string', Rule::in([EventPage::of($training)?->poster])],
            // `dimensions` opens the picture itself, whatever the file says it is.
            'file'              => ['nullable', 'bail', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=1'],
            'poster_alt'        => ['nullable', 'required_with:src,file', 'string', 'max:300'],
            'programme'         => ['nullable', 'list', 'max:100'],
            'programme.*.day'   => ['required', 'integer', 'between:1,' . max(1, count(AttendanceService::dates($training)))],
            'programme.*.time'  => ['nullable', 'string', 'max:40'],
            'programme.*.title' => ['required', 'string', 'max:300'],
            'show_experts'      => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'src.in'                     => 'This poster is no longer on the page. Please choose it again.',
            'mimes'                      => 'The poster must be a JPG, PNG or WebP.',
            'dimensions'                 => 'This picture cannot be opened. Please try another one.',
            'file.max'                   => 'The poster must be 5 MB or smaller.',
            'poster_alt.required_with'   => 'Please describe the poster, for people who cannot see it.',
            'programme.*.day.between'    => 'Please choose one of the days of this event.',
            'programme.*.title.required' => 'Please fill this in.',
        ];
    }
}
