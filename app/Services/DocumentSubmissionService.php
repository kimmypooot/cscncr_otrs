<?php

namespace App\Services;

use App\Models\HrdDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * External document submission intake — the PUBLIC, unauthenticated side of the
 * Document Management module.
 *
 * Port of the legacy root-level encode_document_submit.php,
 * encode_document_lookup.php and encode_document_upload_submit.php. It lets
 * another CSC NCR division get a document into HRD's control log without an HRD
 * account, in two workflows:
 *
 *   ENCODE  — type a document's details; the system assigns the next series
 *             number and creates the row, its verification token and its QR.
 *   UPLOAD  — attach the signed file to an entry encoded earlier, identified by
 *             document type + series number only, with nothing retyped.
 *
 * ---------------------------------------------------------------------------
 * Every narrowing here is load-bearing. Read before changing any of it.
 * ---------------------------------------------------------------------------
 *
 *  1. EVERY submission lands as DRAFT, whatever the request says. This is the
 *     single most important property of the module. A DRAFT's token resolves as
 *     not-found on /verify (HrdDocument::isPubliclyVerifiable()), so nothing
 *     submitted here can present as a genuine, verified official record until an
 *     HRD admin has read it and activated it. The status is set by this class
 *     from a literal, and no request value reaches it.
 *
 *  2. NO sequence number override. The series number is the office's real
 *     outgoing-document numbering, printed on paper. Auto-assignment only; an
 *     anonymous submitter choosing an official number is the wrong side of the
 *     trust boundary. The admin form does allow an override — that difference is
 *     the point, not an oversight.
 *
 *  3. created_by is the submitting DIVISION, from a closed list
 *     (HrdDocument::ALLOWED_SUBMITTER_DIVISIONS), never free text. With no
 *     session there is no actor to derive, and a free-text actor on an
 *     unauthenticated endpoint is an invitation to impersonate an HRD username.
 *
 *  4. The CREATED audit entry says, in its own detail, that the row came from
 *     this public page. Nothing else in the row records that, and HRD needs to
 *     know it at review time.
 *
 *  5. The access code is a SHARED PASSPHRASE, not a login. It identifies nobody
 *     and is shared among a division's staff. It keeps the page out of reach of
 *     people who were never given it, and that is all it does — which is why
 *     every route it guards is also rate-limited, and why a submission is still
 *     confined to DRAFT.
 */
class DocumentSubmissionService
{
    /** Recorded in the CREATED audit entry, so the origin outlives the request. */
    private const ORIGIN_NOTE = 'Public submission via the external document intake page by: ';

    public function __construct(private readonly DocumentService $documents) {}

    // =========================================================================
    // ACCESS GATE
    // =========================================================================

    /**
     * Whether a submitted access code matches the configured one.
     *
     * Three deliberate properties:
     *
     *  - FAIL CLOSED. An unset or blank configured code refuses everything
     *    rather than letting the page through ungated. A deployment that forgot
     *    the key must be unusable, not open.
     *  - CASE-INSENSITIVE. The legacy page uppercases as you type and the code's
     *    alphabet is uppercase letters and digits, so case carries no entropy;
     *    folding both sides forgives a stray Caps Lock without weakening
     *    anything.
     *  - CONSTANT TIME, over fixed-length digests. hash_equals() alone returns
     *    early when the two lengths differ, which leaks the code's length. The
     *    SHA-256 of each is always 64 characters, so comparing digests removes
     *    even that.
     */
    public function accessCodeMatches(?string $submitted): bool
    {
        $expected  = strtoupper(trim((string) config('otrs.document_encode.access_code')));
        $submitted = strtoupper(trim((string) $submitted));

        if ($expected === '' || $submitted === '') {
            return false;
        }

        return hash_equals(hash('sha256', $expected), hash('sha256', $submitted));
    }

    /** True when no access code is configured, so the whole page is closed. */
    public function isClosed(): bool
    {
        return trim((string) config('otrs.document_encode.access_code')) === '';
    }

    // =========================================================================
    // ENCODE: a new entry
    // =========================================================================

    /**
     * Creates one externally-submitted document entry.
     *
     * The attribute array handed to DocumentService::create() is built here from
     * named keys, not spread from the request: that is what makes points 1 and 2
     * of this class's docblock structural rather than a matter of remembering to
     * unset something. `status` is a literal and `sequence_no` is simply absent,
     * so no request value can reach either however the form is posted.
     *
     * @param  array{document_type: string, to_for: string, subject: string, date_issued: string, remarks?: string|null, submitted_by: string}  $fields
     * @return array{document: HrdDocument, series_label: string|null, file_original_name?: string, file_warning?: string}
     */
    public function submitEncodedEntry(array $fields, ?UploadedFile $file = null): array
    {
        $submittedBy = $fields['submitted_by'];

        $result = $this->documents->create(
            [
                'document_type' => $fields['document_type'],
                'to_for'        => $fields['to_for'],
                'subject'       => $fields['subject'],
                'date_issued'   => $fields['date_issued'],
                'remarks'       => $fields['remarks'] ?? null,

                // Forced, never taken from the request. See point 1.
                'status' => 'DRAFT',

                // The file, if any, arrives with the typed details rather than
                // against an existing entry, so this is an ENCODED submission.
                'submission_method' => 'ENCODED',

                // 'sequence_no' is deliberately NOT set. See point 2.
            ],
            // No session, so the division stands in for the actor. See point 3.
            actor: $submittedBy,
            origin: self::ORIGIN_NOTE . $submittedBy . '.',
        );

        /** @var HrdDocument $document */
        $document = $result['document'];

        $out = [
            'document'     => $document,
            'series_label' => $document->seriesLabel(),
        ];

        // Attached AFTER the row is committed, as the legacy handler does. The
        // entry is the thing HRD needs; bytes that fail to STORE must not roll
        // back a submission the division believes it has made, and they can
        // finish it through the Upload workflow. So that failure is a warning on
        // a successful submission, not an error.
        //
        // It can only be a storage failure, not a rejected file: unlike the
        // legacy handler, which validated the upload after the INSERT,
        // SubmitDocumentEntryRequest checks type and size before anything is
        // written, so a bad file is a field error on a submission that never
        // happened rather than an entry with a warning stapled to it.
        if ($file !== null) {
            $attached = $this->documents->attachUploadedFile($document, $file, null);

            if ($attached['status'] === 'success') {
                $out['file_original_name'] = $attached['file_original_name'] ?? null;
            } else {
                $out['file_warning'] = $attached['message'] ?? 'The file could not be attached.';
            }
        }

        return $out;
    }

    // =========================================================================
    // UPLOAD: the signed file for an entry encoded earlier
    // =========================================================================

    /**
     * Entries matching a type + series number that are still awaiting a file.
     *
     * Read-only. Returns only DRAFT, still-ENCODED, file-less rows — an entry
     * HRD has already activated, archived or revoked is not a valid target and
     * is never disclosed here.
     *
     * @return Collection<int, HrdDocument>
     */
    public function findPendingMatches(string $documentType, int $sequenceNo)
    {
        return $this->documents->findPendingEncodedEntries($documentType, $sequenceNo);
    }

    /**
     * Attaches a signed file to an entry encoded earlier.
     *
     * Creates nothing: the row already exists, with its code, token and QR from
     * when it was encoded. The submitter only said WHICH entry they mean, so the
     * work here is re-proving server-side that it is still a legal target and
     * then storing the bytes.
     *
     * The eligibility check is re-run under a row lock and never trusts the
     * client's own description of the row. Between the lookup and this call HRD
     * may have activated it, someone may have attached a file to it, or the id
     * may simply not be the one the lookup returned — the lock is what stops two
     * concurrent uploads both seeing a NULL file_path and both "succeeding".
     *
     * The document stays DRAFT either way: attaching a file is not approval.
     *
     * @return array{status: string, message?: string, document?: HrdDocument, file_original_name?: string}
     */
    public function attachSignedFile(
        int $documentId,
        string $documentType,
        int $sequenceNo,
        UploadedFile $file,
    ): array {
        try {
            return DB::transaction(function () use ($documentId, $documentType, $sequenceNo, $file) {
                $document = HrdDocument::query()
                    ->notDeleted()
                    ->whereKey($documentId)
                    ->lockForUpdate()
                    ->first();

                // One message for "no such entry" and for "that is not the entry
                // you described": the id is a sequential integer and this route
                // is unauthenticated, so the response must not confirm which
                // ids exist.
                if (! $document
                    || $document->document_type !== $documentType
                    || (int) $document->sequence_no !== $sequenceNo) {
                    return [
                        'status'  => 'error',
                        'message' => 'That entry could not be found. Please look it up again.',
                    ];
                }

                if ($document->status !== 'DRAFT'
                    || $document->submission_method !== 'ENCODED'
                    || ! empty($document->file_path)) {
                    return [
                        'status'  => 'error',
                        'message' => 'This entry is no longer available for upload — it may already have a '
                            . 'file attached, or HRD may have since activated or archived it. Please look it up again.',
                    ];
                }

                $attached = $this->documents->attachUploadedFile($document, $file, null);

                if ($attached['status'] !== 'success') {
                    // Safe to return rather than roll back: every rejection
                    // inside attachUploadedFile() happens before it writes
                    // anything, so the transaction commits having changed
                    // nothing. A failure after the write would be an exception,
                    // which the catch below turns into a rollback.
                    return [
                        'status'  => 'error',
                        'message' => $attached['message'] ?? 'The file could not be attached.',
                    ];
                }

                // Marks that the FILE came through this workflow, so the HRD
                // repository can tell it apart from one uploaded with the
                // original encode.
                $document->update(['submission_method' => 'UPLOADED']);

                $this->documents->logAudit(
                    $document->id,
                    'SUBMISSION_METHOD_CHANGED',
                    null,
                    'ENCODED -> UPLOADED: signed file attached via the public document intake page',
                    false,
                );

                return [
                    'status'             => 'success',
                    'document'           => $document->refresh(),
                    'file_original_name' => $attached['file_original_name'] ?? null,
                ];
            });
        } catch (Throwable $e) {
            Log::error('[DocumentSubmissionService::attachSignedFile] ' . $e->getMessage());

            return [
                'status'  => 'error',
                'message' => 'A server error occurred while uploading your document.',
            ];
        }
    }
}
