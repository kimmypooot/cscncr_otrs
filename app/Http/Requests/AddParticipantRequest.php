<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Staff adding a participant, as the legacy Add Participant window did.
 *
 * The public rules, except that the training need not be published and a few
 * employment details may be left blank.
 */
class AddParticipantRequest extends RegisterParticipantRequest
{
    private const MAY_BE_BLANK = ['salary_grade', 'position_level', 'employment_status'];

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $blanks = array_map(fn () => '', array_flip(array_filter(
            self::MAY_BE_BLANK,
            fn (string $field): bool => blank($this->input($field)),
        )));

        $this->merge($blanks);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();

        // Staff enter the age: they often do not know the date of birth. Only the person can sign.
        unset($rules['birthdate'], $rules['supervisory_document'], $rules['signature']);
        $rules['age'] = ['required', 'integer', 'min:18', 'max:99'];
        $rules['training_id'] = ['required', 'integer', Rule::exists('trainings', 'id')];

        foreach (self::MAY_BE_BLANK as $field) {
            $rules[$field][0] = 'present';
        }

        return $rules;
    }

    protected function supervisoryRuleApplies(): bool
    {
        return false;
    }

    protected function gradeRequired(): bool
    {
        return false;
    }
}
