<?php

namespace App\Http\Requests;

use App\Models\HrdDocument;
use Illuminate\Validation\Rule;

/**
 * Validation for the public "Encode Document" submission.
 *
 * Narrower than StoreDocumentRequest on purpose, and the omissions matter more
 * than the rules:
 *
 *   NO `status`      — every submission is forced to DRAFT by
 *                      DocumentSubmissionService. Not validated here because it
 *                      is not accepted here at all.
 *   NO `sequence_no` — the official series number is auto-assigned. An
 *                      anonymous submitter does not choose one.
 *
 * validated() returns only the keys below, so even a request that posts
 * `status=ACTIVE&sequence_no=1` hands the service nothing it could use. The
 * service forces both again regardless; two layers, because this is the
 * property the whole module rests on.
 */
class SubmitDocumentEntryRequest extends PublicDocumentIntakeRequest
{
    /**
     * Widest and narrowest dates accepted.
     *
     * The legacy handler accepted any parseable date. date_issued sets
     * series_year, so an unauthenticated submitter could otherwise open a
     * "Regional Office Order No. 1, s. 1904" series on a whim. A document is
     * sometimes dated slightly ahead of when it is encoded, so the upper bound
     * is a year out rather than today.
     */
    private const EARLIEST_YEAR = 2020;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return array_merge($this->accessCodeRules(), [
            // Closed set. A variant spelling would silently open a second,
            // orphaned numbering series for what should be one continuous run.
            'document_type' => ['required', Rule::in(HrdDocument::ALLOWED_DOCUMENT_TYPES)],

            // Column widths, so an over-long value is a field message rather
            // than a database error.
            'to_for'  => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],

            'date_issued' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . self::EARLIEST_YEAR . '-01-01',
                'before_or_equal:' . now()->addYear()->toDateString(),
            ],

            // Tighter than the admin form's 5000: this is unauthenticated input
            // and the form's own limit is 1000.
            'remarks' => ['nullable', 'string', 'max:1000'],

            // "Submitted By", not a username. With no session there is no actor
            // to derive, and free text here would let anyone type an HRD
            // username into the created_by column.
            'submitted_by' => ['required', Rule::in(HrdDocument::ALLOWED_SUBMITTER_DIVISIONS)],

            // Optional on this workflow — the signed copy often does not exist
            // yet when a document is first encoded. `extensions` checks the
            // claimed extension and `mimes` the file's real content type; both
            // are required to agree, and DocumentService::attachUploadedFile()
            // re-checks the pair with finfo before storing a single byte.
            'document_file' => [
                'nullable', 'file', 'max:5120',
                'extensions:pdf,jpg,jpeg,png',
                'mimes:pdf,jpg,jpeg,png',
            ],
        ]);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'to_for'  => $this->cleanText($this->input('to_for')),
            'subject' => $this->cleanText($this->input('subject')),
            'remarks' => $this->cleanText($this->input('remarks')),
        ]);
    }

    public function messages(): array
    {
        return [
            'submitted_by.required' => 'Choose the division submitting this entry.',
            'submitted_by.in'       => 'Choose the division submitting this entry.',
            'document_type.in'      => 'Choose one of the listed document types.',
            'document_file.max'     => 'The file is too large (max 5MB). Please compress it first.',
            'document_file.mimes'   => 'Only PDF, JPG and PNG files are accepted.',
            'document_file.extensions' => 'Only PDF, JPG and PNG files are accepted.',
            'date_issued.before_or_equal' => 'That date is too far in the future.',
            'date_issued.after_or_equal'  => 'That date is too far in the past to encode here.',
        ];
    }
}
