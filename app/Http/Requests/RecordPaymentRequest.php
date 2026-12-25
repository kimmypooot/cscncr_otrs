<?php

namespace App\Http\Requests;

use App\Models\Participant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Recording a payment decision.
 *
 * `status` is a closed list and not free text: it decides whether someone is
 * treated as having paid, so an unexpected value must be a rejection, never a
 * stored string nobody filters on later.
 */
class RecordPaymentRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(Participant::PAYMENT_STATUSES)],

            // Official receipt number. Free text in the legacy column (varchar
            // 12) because receipts are issued outside this system and their
            // format has changed over the years.
            'orno'   => ['nullable', 'string', 'max:12'],
            'ordate' => ['nullable', 'date'],

            'collecting_officer' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'That is not a payment status.',
        ];
    }

    /** The receipt date as the legacy column stores it, or null. */
    public function receiptDate(): ?string
    {
        $value = $this->validated()['ordate'] ?? null;

        return $value === null ? null : CarbonImmutable::parse((string) $value)->toDateString();
    }
}
