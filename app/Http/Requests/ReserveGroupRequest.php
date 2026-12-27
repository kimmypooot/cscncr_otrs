<?php

namespace App\Http\Requests;

use App\Services\SlotService;
use Illuminate\Foundation\Http\FormRequest;

/** The employees an agency reserves slots for. Only names and emails: each person gives the rest, and their consent, themselves. */
class ReserveGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Rows left blank are not people.
        $people = array_filter(
            array_map(fn (mixed $row): array => array_map(
                fn (string $field): string => trim(RegisterParticipantRequest::foldToLatin1(is_scalar($row[$field] ?? null) ? (string) $row[$field] : '')),
                ['fname' => 'fname', 'lname' => 'lname', 'email' => 'email'],
            ), array_filter((array) $this->input('people'), is_array(...))),
            fn (array $row): bool => implode('', $row) !== '',
        );

        $this->merge(['people' => array_map(fn (array $row): array => [
            'fname' => mb_strtoupper($row['fname']),
            'lname' => mb_strtoupper($row['lname']),
            'email' => mb_strtolower($row['email']),
        ], $people)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Letters only: the names go into an email to somebody else, so they must not carry a link.
        $name = ['required', 'string', 'max:64', "regex:/^[\p{L}][\p{L} .'\-]*$/u"];

        return [
            'people'         => ['required', 'array', 'max:' . SlotService::GROUP_LIMIT],
            'people.*.fname' => $name,
            'people.*.lname' => $name,
            'people.*.email' => ['required', 'string', 'email:rfc', 'max:64', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'people.required'         => 'Enter at least one person.',
            'people.max'              => 'You can reserve up to ' . SlotService::GROUP_LIMIT . ' slots.',
            'people.*.fname.required' => 'Enter the first name.',
            'people.*.lname.required' => 'Enter the last name.',
            'people.*.email.required' => 'Enter the email address.',
            'people.*.email.email'    => 'Enter a valid email address.',
            'people.*.email.distinct' => 'This email address is on the list twice. Each person needs their own.',
            'people.*.*.regex'        => 'Use letters only.',
            'people.*.*.max'          => 'This is too long.',
        ];
    }
}
