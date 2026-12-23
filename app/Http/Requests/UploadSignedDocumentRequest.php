<?php

namespace App\Http\Requests;

use App\Models\HrdDocument;
use Illuminate\Validation\Rule;

/**
 * Validation for the public "Upload Document" submission.
 *
 * `document_id` is validated only as a positive integer here, NOT with
 * Rule::exists(): an exists rule on an unauthenticated route is an existence
 * oracle for a sequential id. DocumentSubmissionService::attachSignedFile()
 * resolves the row under a lock and returns one indistinguishable message for
 * "no such entry" and "that is not the entry you described".
 *
 * The file is REQUIRED on this workflow — attaching it is the entire point —
 * where it is optional when a document is first encoded.
 */
class UploadSignedDocumentRequest extends PublicDocumentIntakeRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return array_merge($this->accessCodeRules(), [
            'document_id' => ['required', 'integer', 'min:1'],

            // Carried back from the lookup and re-checked server-side against
            // the locked row, so a tampered id has to match a real entry's type
            // and number as well.
            'document_type' => ['required', Rule::in(HrdDocument::ALLOWED_DOCUMENT_TYPES)],
            'sequence_no'   => ['required', 'integer', 'min:1', 'max:999999'],

            'document_file' => [
                'required', 'file', 'max:5120',
                'extensions:pdf,jpg,jpeg,png',
                'mimes:pdf,jpg,jpeg,png',
            ],
        ]);
    }

    public function messages(): array
    {
        return [
            'document_file.required'   => 'Please attach the signed document file.',
            'document_file.max'        => 'The file is too large (max 5MB). Please compress it first.',
            'document_file.mimes'      => 'Only PDF, JPG and PNG files are accepted.',
            'document_file.extensions' => 'Only PDF, JPG and PNG files are accepted.',
        ];
    }
}
