<?php

namespace App\Http\Requests;

use App\Enums\CertificateType;
use App\Rules\PrintableOnCertificate;
use App\Services\CertificateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a certificate needs that the registration does not hold.
 *
 * The person's name, the training and its dates are read from the record, never
 * from the request, so a request cannot change whose certificate this is.
 */
class IssueCertificateRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'type'      => ['required', Rule::enum(CertificateType::class)],
            'venue'     => ['required', 'string', 'max:254', new PrintableOnCertificate],
            // An Appearance prints no hours.
            'hours'     => ['nullable', 'required_unless:type,appearance', 'integer', 'min:1', 'max:999'],
            'hour_type' => ['nullable', 'required_unless:type,appearance', Rule::in(CertificateService::HOUR_TYPES)],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'hours.required_unless'     => 'Enter the training hours.',
            'hour_type.required_unless' => 'Choose the level.',
            'hour_type.in'              => 'That is not a training level.',
        ];
    }

    /** @return array{CertificateType, string, int|null, string|null} In the order CertificateService takes them. */
    public function details(): array
    {
        $validated = $this->validated();
        $hours = $validated['hours'] ?? null;

        return [CertificateType::from($validated['type']), trim($validated['venue']), $hours === null ? null : (int) $hours, $validated['hour_type'] ?? null];
    }
}
