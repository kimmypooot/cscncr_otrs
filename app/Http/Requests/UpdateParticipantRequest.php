<?php

namespace App\Http\Requests;

use App\Http\Requests\RegisterParticipantRequest as Registration;
use App\Models\Participant;
use App\Support\Office;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Staff editing a participant's own details.
 *
 * The allowlist here is narrower than the registration form's on purpose: it
 * covers exactly the fields the legacy edit modal exposes. Anything outside it
 * is dropped rather than rejected, because this is an edit form and a stray key
 * is far more likely to be a stale client than an attack — but it must not
 * reach the row either way.
 *
 * Payment fields are NOT here. They go through the payment endpoint so the
 * change is audited under PAYMENT_STATUS_CHANGED, which is the verb an auditor
 * searches for.
 */
class UpdateParticipantRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            // Column widths mirror the legacy schema; exceeding one would be
            // silently truncated by MySQL in non-strict mode.
            // `sometimes`: the form sends what changed, so a bad old value elsewhere blocks nothing.
            'fname'             => ['sometimes', 'required', 'string', 'max:64'],
            'mname'             => ['nullable', 'string', 'max:64'],
            'lname'             => ['sometimes', 'required', 'string', 'max:64'],
            'email'             => ['sometimes', 'required', 'email', 'max:64'],
            'gender'            => ['nullable', Rule::in(Registration::GENDERS)],
            'age'               => ['sometimes', 'required', 'integer', 'min:16', 'max:99'],
            'civilstatus'       => ['nullable', Rule::in(Registration::CIVIL_STATUSES)],
            'mobileno'          => ['nullable', 'string', 'max:16'],
            'positiontitle'     => ['nullable', 'string', 'max:254'],
            'position_level'    => ['nullable', Rule::in(Registration::POSITION_LEVELS)],
            'employment_status' => ['nullable', Rule::in(Registration::EMPLOYMENT_STATUSES)],
            'sector'            => ['nullable', Rule::in(Registration::SECTORS)],
            'agency_name'       => ['nullable', 'string', 'max:254'],
            'agency_unit'       => ['nullable', 'string', 'max:254'],
            'agency_address'    => ['nullable', 'string', 'max:254'],
            'home_address'      => ['nullable', 'string', 'max:254'],
            'food_restrictions' => ['nullable', 'string', 'max:254'],
            'remarks'           => ['nullable', 'string', 'max:254'],

            // Only HRD may reassign an office; the service drops this for a
            // field office even if it arrives. Validated here regardless so an
            // invalid code never reaches the column.
            'location' => ['nullable', Rule::in(Office::CODES)],

            'status_training' => ['nullable', Rule::in(Participant::TRAINING_STATUSES)],
            'prime_hrm_discount' => ['nullable', Rule::in(['Yes', 'No'])],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->all() as $field => $value) {
                if (is_string($value) && ! Registration::isLatin1Representable(Registration::foldToLatin1($value))) {
                    $validator->errors()->add(
                        $field,
                        'This field contains a character that cannot be stored. Please use plain text.',
                    );
                }
            }
        }];
    }

    /**
     * Only the keys that were actually submitted, folded to latin1.
     *
     * The column set is latin1_swedish_ci. A name with a character outside
     * that range would be mangled or rejected at write time, so it is folded
     * here — the same handling registration uses.
     *
     * @return array<string,mixed>
     */
    public function attributesToUpdate(): array
    {
        $validated = $this->validated();
        $clean = [];

        foreach ($validated as $key => $value) {
            if ($value === null) {
                // Emptied by the user (the columns are NOT NULL); these three always hold a value.
                if (! in_array($key, ['location', 'status_training', 'prime_hrm_discount'], true)) {
                    $clean[$key] = '';
                }

                continue;
            }

            $clean[$key] = is_string($value)
                ? Registration::foldToLatin1(trim($value))
                : $value;
        }

        // Match the legacy casing conventions, which the whole roster relies on.
        foreach (['fname', 'mname', 'lname'] as $key) {
            if (isset($clean[$key])) {
                $clean[$key] = mb_strtoupper($clean[$key]);
            }
        }

        if (isset($clean['email'])) {
            $clean['email'] = mb_strtolower($clean['email']);
        }

        return $clean;
    }
}
