<?php

namespace App\Http\Requests;

use App\Services\DocumentSubmissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Shared base for the three public document-intake requests.
 *
 * Its only job is the access-code gate, in one place, so the encode, lookup and
 * upload endpoints cannot drift apart in how they check it — the usual way an
 * unauthenticated endpoint ends up with a weaker gate than its siblings.
 *
 * The comparison itself lives in DocumentSubmissionService::accessCodeMatches().
 * This reports a failure as a field-level error on `access_code` so the form can
 * point at the right input.
 *
 * NOTE: the rate limit for these routes is applied by `throttle` middleware, not
 * here. Middleware runs BEFORE validation, which is the whole point: a limit
 * applied inside the controller would be reached only after the access code had
 * already been checked, and so would not slow a brute force down at all.
 */
abstract class PublicDocumentIntakeRequest extends FormRequest
{
    /** Public by definition — the access code below is the only gate. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules every intake request carries. Subclasses merge their own in.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function accessCodeRules(): array
    {
        return [
            // max:64 only bounds the input; the value itself is checked below.
            'access_code' => ['required', 'string', 'max:64'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Only once the field itself is present and well-formed, so a blank
            // submission reports "required" rather than "invalid".
            if ($validator->errors()->has('access_code')) {
                return;
            }

            if (! app(DocumentSubmissionService::class)->accessCodeMatches($this->input('access_code'))) {
                // Deliberately generic, and identical for every failure mode:
                // wrong code, no code configured, nearly-right code. It must
                // never hint at how close a guess was.
                $validator->errors()->add('access_code', 'Invalid access code.');
            }
        });
    }

    /**
     * Mirrors the legacy handlers' strip_tags() on free text.
     *
     * Values are stored as plain trimmed text, NOT pre-escaped: every render
     * path escapes at output time, so escaping here as well would double-encode
     * and corrupt the stored value.
     */
    protected function cleanText(?string $value): ?string
    {
        return $value === null ? null : trim(strip_tags($value));
    }
}
