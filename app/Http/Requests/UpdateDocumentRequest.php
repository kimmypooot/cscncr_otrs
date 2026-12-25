<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Note what is absent: document_type and date_issued.
 *
 * Together they pick the numbering series, and both are locked after creation.
 * Changing either would move a document between series or re-year it, orphaning
 * the number already allocated to it. They are not merely omitted from the form
 * — they must not be accepted from the request at all.
 */
class UpdateDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'to_for'      => ['required', 'string', 'max:255'],
            'subject'     => ['required', 'string', 'max:255'],
            'remarks'     => ['nullable', 'string', 'max:5000'],
            'sequence_no' => ['required', 'integer', 'min:1', 'max:999999'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (?string $value) => $value === null ? null : trim(strip_tags($value));

        $this->merge([
            'to_for'  => $clean($this->input('to_for')),
            'subject' => $clean($this->input('subject')),
            'remarks' => $clean($this->input('remarks')),
        ]);
    }
}
