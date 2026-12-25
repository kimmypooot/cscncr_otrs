<?php

namespace App\Http\Requests;

use App\Models\HrdDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Closed set, enforced here as well as in the model constant. An
            // unrecognised type would silently start a second numbering series
            // for what should be one continuous run.
            'document_type' => ['required', Rule::in(HrdDocument::ALLOWED_DOCUMENT_TYPES)],

            'to_for'      => ['required', 'string', 'max:255'],
            'subject'     => ['required', 'string', 'max:255'],
            'date_issued' => ['required', 'date'],
            'remarks'     => ['nullable', 'string', 'max:5000'],

            // Blank means auto-assign the next free number. A value means HRD is
            // matching the paper logbook or backfilling, which is allowed —
            // DocumentService checks it for a collision.
            'sequence_no' => ['nullable', 'integer', 'min:1', 'max:999999'],

            // Only DRAFT and ACTIVE are valid starting states; the service
            // coerces anything else, and this rejects it outright.
            'status' => ['required', Rule::in(['DRAFT', 'ACTIVE'])],
        ];
    }

    /**
     * Mirrors the legacy endpoints' strip_tags() on the free-text fields.
     *
     * Values are stored as plain trimmed text, NOT pre-escaped: every render
     * path escapes at output time, so escaping here too would double-encode
     * ("&" becoming "&amp;amp;") and corrupt the value when it round-trips back
     * into the edit form.
     */
    protected function prepareForValidation(): void
    {
        $clean = fn (?string $value) => $value === null ? null : trim(strip_tags($value));

        $this->merge([
            'to_for'      => $clean($this->input('to_for')),
            'subject'     => $clean($this->input('subject')),
            'remarks'     => $clean($this->input('remarks')),
            'sequence_no' => $this->input('sequence_no') === '' ? null : $this->input('sequence_no'),
        ]);
    }
}
