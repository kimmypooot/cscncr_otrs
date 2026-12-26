<?php

namespace App\Http\Requests;

use App\Mail\ParticipantNotice;
use App\Support\EmailFillIns;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Saving a template, and previewing one before it is saved. */
class EmailTemplateRequest extends FormRequest
{
    /** The routes are behind the 'hrd' middleware. */
    public function authorize(): bool
    {
        return true;
    }

    /** The built-in email being edited, if it is one. */
    public function code(): ?string
    {
        $key = (string) ($this->route('key') ?? $this->input('key'));

        return isset(ParticipantNotice::LABELS[$key]) ? $key : null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $code = $this->code();

        return [
            // A built-in email keeps its name, and a preview does not show one.
            'name' => [
                Rule::excludeIf($code !== null || $this->routeIs('email-templates.preview')),
                'required', 'string', 'max:100',
                Rule::notIn(ParticipantNotice::LABELS),
                Rule::unique('email_templates', 'name')->ignore((int) $this->route('key')),
            ],
            'subject' => ['required', 'string', 'max:200', $this->fillIns(EmailFillIns::for($code, subject: true))],
            'body'    => [
                'required', 'string', 'max:10000', $this->fillIns(EmailFillIns::for($code)),
                function (string $attribute, string $value, Closure $fail) use ($code): void {
                    if ($code === ParticipantNotice::ZOOM_LINK && ! preg_match('/\{zoom_(link|button)\}/', $value)) {
                        $fail('Keep {zoom_link} or {zoom_button}, or participants cannot join.');
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'Another template already has this name.',
            'name.not_in' => 'Another template already has this name.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'message'];
    }

    /** @param  array<string,string>  $allowed */
    private function fillIns(array $allowed): Closure
    {
        return function (string $attribute, string $value, Closure $fail) use ($allowed): void {
            $problem = EmailFillIns::problem($value, $allowed);

            if ($problem !== null) {
                $fail($problem);
            }
        };
    }
}
