<?php

namespace App\Http\Requests;

use App\Services\CertificateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The two things a certificate needs that the participant's row does not hold.
 *
 * Everything else printed on a certificate — the person's name, the programme,
 * its dates — is read from the participant record, never from the request. The
 * legacy form posted the programme name and the date as free text alongside an
 * uploaded CSV of names, which meant the certificate said whatever the person
 * generating it typed. Narrowing the request to these two fields is the point:
 * a request body cannot change whose certificate this is or what it is for.
 *
 * Note what is NOT here. The legacy form also required a `venue`, validated it,
 * and then never printed it — it appears nowhere in the generated PDF. It is
 * not collected here rather than being collected and discarded.
 */
class IssueCertificateRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            // Credited hours. Bounded on both sides: 0 would print
            // "(Credit of [0] ... Training Hours)" on a real certificate, and
            // no CSC programme runs past a couple of hundred hours.
            'hours' => ['required', 'integer', 'min:1', 'max:999'],

            'hour_type' => ['required', Rule::in(CertificateService::HOUR_TYPES)],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'hour_type.in' => 'That is not a training level.',
        ];
    }

    public function hours(): int
    {
        return (int) $this->validated()['hours'];
    }

    public function hourType(): string
    {
        return (string) $this->validated()['hour_type'];
    }
}
