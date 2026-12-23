<?php

namespace App\Http\Requests;

use App\Services\CollectingOfficerService;
use App\Support\Office;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding a collecting officer.
 *
 * The legacy add_co.php took `$_POST['name']`, `position` and `location`
 * straight into the INSERT with the comment "Validate and sanitize the input
 * data as needed" above it and no validation underneath, so a blank officer or
 * a location that is not a CSC office was storable. All three columns are
 * varchar(64) NOT NULL.
 */
class StoreCollectingOfficerRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            // max:64 is the real column width, not a guess. Under Laravel's
            // strict sql_mode an over-long value errors rather than being
            // truncated, so the bound has to be here.
            'name'     => ['required', 'string', 'max:64'],
            'position' => ['required', 'string', 'max:64'],

            // Closed vocabulary. The officer's office decides which field
            // office sees them in the payment dropdown, so a typo quietly
            // hides them from everyone.
            'location' => ['required', Rule::in(Office::CODES)],
        ];
    }

    /**
     * Mirrors the legacy endpoints' strip_tags() on free text.
     *
     * Stored as plain trimmed text, not pre-escaped — every render path escapes
     * at output time, so escaping here as well would double-encode a name like
     * "Garduque, Jr." the moment it round-tripped through the edit form.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name'     => trim(strip_tags((string) $this->input('name'))),
            'position' => trim(strip_tags((string) $this->input('position'))),
            'location' => Office::normalize($this->input('location')),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // The table is latin1_swedish_ci. The service folds the usual
            // Word punctuation; anything that survives folding and still has
            // no latin1 representation is rejected here rather than being
            // mangled on the way into the column.
            foreach (['name', 'position'] as $field) {
                $value = (string) $this->input($field);

                if ($value !== '' && ! CollectingOfficerService::isLatin1Representable(
                    CollectingOfficerService::foldToLatin1($value)
                )) {
                    $validator->errors()->add(
                        $field,
                        'This field contains a character that cannot be stored. Please use plain text.',
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'location.in' => 'Select a CSC regional or field office.',
        ];
    }

    /**
     * Exactly the three columns, and nothing a stray key could add.
     *
     * validated() would also carry `rewrite_references` on the edit form,
     * which is a decision for the service, not a column.
     *
     * @return array{name:string,position:string,location:string}
     */
    public function officerAttributes(): array
    {
        $validated = $this->validated();

        return [
            'name'     => (string) $validated['name'],
            'position' => (string) $validated['position'],
            'location' => (string) $validated['location'],
        ];
    }
}
