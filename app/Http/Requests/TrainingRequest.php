<?php

namespace App\Http\Requests;

use App\Models\Training;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The validation shared by creating and editing a training programme.
 *
 * Two things here are not decoration:
 *
 *  1. `status` IS NOT A FIELD. It is the publish gate — `status = 'Active'` is
 *     the whole of what makes a programme visible on the public catalogue — and
 *     the legacy edit form offered it as an ordinary Active/Inactive dropdown
 *     sitting next to the registration deadline. Here it is accepted from no
 *     request at all; publishing goes through its own route, its own
 *     confirmation and its own audit entry. If you are tempted to add it back
 *     to rules(), that is the mistake this class exists to prevent.
 *
 *  2. `trainings` is latin1_swedish_ci, and Laravel runs strict sql_mode where
 *     the server's global mode does not. A curly quote pasted from Word into a
 *     programme description therefore errors the INSERT outright rather than
 *     being mangled. Input is folded to ASCII here and anything still
 *     unrepresentable is a validation message, not a 500.
 *
 * `link` is how participants join online. Optional, because the meeting is
 * often made after the training is added. It is NOT NULL with no default, and
 * older rows hold '.', so '.' is still what "no link" is stored as.
 */
abstract class TrainingRequest extends FormRequest
{
    /**
     * Free text bound for latin1 columns.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // varchar(254). The longest stored name is 139 characters.
            'name'     => ['required', 'string', 'max:254'],
            'location' => ['required', 'string', 'max:254'],

            'start_date' => ['required', 'date'],
            'end_date'   => ['required', 'date', 'after_or_equal:start_date'],

            // Every one of the 90 stored rows has deadline <= start_date, and a
            // deadline after the programme begins would let someone register
            // for something already under way.
            'deadline' => ['required', 'date', 'before_or_equal:start_date'],

            'mode'        => ['required', Rule::in(Training::ENTRY_MODES)],

            // varchar(254), latin1.
            'link'        => ['exclude_if:mode,Face to Face', 'nullable', 'ascii', 'url:https', 'max:254'],

            'level'       => ['required', Rule::in(Training::LEVELS)],
            'status_trng' => ['required', Rule::in(Training::CYCLES)],

            // Optional here so a training from before the field existed can still
            // be edited. StoreTrainingRequest requires it.
            'pillar' => ['nullable', Rule::in(Training::PILLARS)],

            // Pesos, whole. `fee` is varchar(12) holding things like "3,200"
            // and "0" — see Training::feeLabel(), which treats it as display
            // text. prepareForValidation() reduces whatever was typed to digits
            // and TrainingService writes back one canonical grouped form, so the
            // column stops accumulating a third spelling of the same amount.
            'fee' => ['required', 'integer', 'min:0', 'max:9999999'],

            // int(12) in the schema, but a slot count is a room, not a counter;
            // a four-digit cap catches a fat-fingered extra zero.
            'slots' => ['required', 'integer', 'min:1', 'max:9999'],

            // Both are TEXT columns. The longest stored target is 240
            // characters and the longest description 814.
            'target'      => ['required', 'string', 'max:2000'],
            'description' => ['required', 'string', 'max:5000'],

            // varchar(12), '' on 89 rows and 'Yes' on one. Sent as a checkbox.
            'special_event' => ['nullable', 'boolean'],

            // Management's override: keep registration open past the deadline.
            'allow_late_registration' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'end_date.after_or_equal'     => 'The end date cannot be earlier than the start date.',
            'deadline.before_or_equal'    => 'The registration deadline must fall on or before the start date.',
            'link.url'                    => 'Enter the full link, starting with https://',
            'link.max'                    => 'This link is too long to store. Use the shorter link from the meeting platform.',
            'fee.integer'                 => 'Enter the fee in whole pesos, or 0 if there is none.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (?string $value) => $value === null
            ? null
            : RegisterParticipantRequest::foldToLatin1(trim(strip_tags($value)));

        $this->merge([
            'name'        => $clean($this->input('name')),
            'location'    => $clean($this->input('location')),
            'target'      => $clean($this->input('target')),
            'description' => $clean($this->input('description')),

            // "₱3,200" / "3,200" / "3200" all mean the same amount. Reduced to
            // digits before the integer rule sees it.
            'fee' => preg_replace('/[^0-9]/', '', (string) $this->input('fee')),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Anything that survived folding and still cannot be stored in a
            // latin1 column is reported as a field error rather than left to
            // fail the INSERT.
            foreach (['name', 'location', 'target', 'description'] as $field) {
                $value = $this->input($field);

                if (is_string($value) && ! RegisterParticipantRequest::isLatin1Representable($value)) {
                    $validator->errors()->add(
                        $field,
                        'This field contains a character that cannot be stored. Please use plain text.',
                    );
                }
            }
        });
    }

    /**
     * The attributes TrainingService writes, normalised.
     *
     * @return array<string,mixed>
     */
    public function trainingAttributes(): array
    {
        $validated = $this->validated();

        return [
            'name'        => $validated['name'],
            'location'    => $validated['location'],
            'start_date'  => $validated['start_date'],
            'end_date'    => $validated['end_date'],
            'deadline'    => $validated['deadline'],
            'mode'        => $validated['mode'],
            'link'        => $validated['link'] ?? '.',
            'level'       => $validated['level'],
            'pillar'      => $validated['pillar'] ?? '',
            'status_trng' => $validated['status_trng'],
            'slots'       => (int) $validated['slots'],
            'target'      => $validated['target'],
            'description' => $validated['description'],

            // One canonical spelling, e.g. "3,200". '0' stays '0', which
            // Training::feeLabel() renders as "Free".
            'fee' => number_format((int) $validated['fee']),

            // Stored as the legacy flag, not a boolean: the column is
            // varchar(12) and the one row that uses it holds 'Yes'.
            'special_event' => ($validated['special_event'] ?? false) ? 'Yes' : '',

            'allow_late_registration' => (bool) ($validated['allow_late_registration'] ?? false),
        ];
    }
}
