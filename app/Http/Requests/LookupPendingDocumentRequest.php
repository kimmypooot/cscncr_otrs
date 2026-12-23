<?php

namespace App\Http\Requests;

use App\Models\HrdDocument;
use Illuminate\Validation\Rule;

/**
 * Validation for the public "Upload Document" lookup.
 *
 * A read, not a write — it finds the already-encoded entry a division means to
 * attach a signed file to, so they do not retype details they have already
 * given. It is still gated by the access code and rate-limited, because what it
 * returns is a document's recipient and subject.
 */
class LookupPendingDocumentRequest extends PublicDocumentIntakeRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return array_merge($this->accessCodeRules(), [
            'document_type' => ['required', Rule::in(HrdDocument::ALLOWED_DOCUMENT_TYPES)],

            // The series number as printed on the document, not a row id.
            'sequence_no' => ['required', 'integer', 'min:1', 'max:999999'],
        ]);
    }
}
