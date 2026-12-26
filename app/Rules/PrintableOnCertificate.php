<?php

namespace App\Rules;

use App\Support\CertificatePdf;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Refuses a character the certificate fonts do not have, which would print as "?". */
class PrintableOnCertificate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! CertificatePdf::canPrint($value)) {
            $fail('This has a character that cannot be printed on a certificate.');
        }
    }
}
