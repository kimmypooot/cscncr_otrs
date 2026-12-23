<?php

namespace App\Http\Controllers;

use App\Http\Requests\LookupPendingDocumentRequest;
use App\Http\Requests\SubmitDocumentEntryRequest;
use App\Http\Requests\UploadSignedDocumentRequest;
use App\Models\HrdDocument;
use App\Services\DocumentSubmissionService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The PUBLIC external document submission intake.
 *
 * Port of the legacy dokumento.php (its own docblock still calls it
 * encode-document.php) and the three handlers behind it. Another CSC NCR
 * division uses this to get a document into HRD's control log without an HRD
 * account.
 *
 * No `auth`, no `hrd` middleware — by design. What stands in for them:
 *
 *   - a SHARED PASSPHRASE, checked in every request class via
 *     DocumentSubmissionService::accessCodeMatches(). It is not a login: it
 *     authenticates nobody and a whole division shares it. It keeps the page out
 *     of reach of anyone who was not given it, and nothing more.
 *   - `throttle` middleware on every route (see routes/web.php). It is applied
 *     as middleware rather than in these methods specifically so it runs BEFORE
 *     validation — a limit checked inside a controller is reached only after the
 *     passphrase has already been tested, and so does not slow a brute force.
 *   - the framework's CSRF token, via the `web` group.
 *   - and the property none of the above provides: every submission lands as
 *     DRAFT and can never present as a verified record until an HRD admin
 *     activates it. See DocumentSubmissionService.
 *
 * This controller holds no rules of its own. Everything that decides what a
 * submission becomes lives in the service, so there is one place to read rather
 * than a guarantee spread across request handling.
 */
class DocumentSubmissionController extends Controller
{
    public function __construct(private readonly DocumentSubmissionService $submissions)
    {
    }

    /** The form. Both workflows live on one page, as they do in the legacy app. */
    public function create(): Response
    {
        return Inertia::render('public/SubmitDocument', [
            'documentTypes' => HrdDocument::ALLOWED_DOCUMENT_TYPES,
            'divisions'     => HrdDocument::ALLOWED_SUBMITTER_DIVISIONS,

            // No passphrase configured means the page is shut, not open. Said
            // plainly rather than letting every submission fail as "invalid
            // access code", which would send a division hunting for a code that
            // would not work anyway.
            'closed' => $this->submissions->isClosed(),

            'maxFileMb' => 5,

            // Flashed by lookup(), read once. Null on a first visit and on any
            // reload, so a looked-up document's details are not sitting in a
            // URL or recoverable by revisiting the page.
            'lookup' => session('lookup'),
        ]);
    }

    /**
     * "Encode Document": a new entry, with an optional file.
     *
     * Only the validated keys reach the service, and the service builds the
     * insert itself — `status` and `sequence_no` are not accepted on this route
     * at all.
     */
    public function store(SubmitDocumentEntryRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Named keys rather than the whole validated array: the six fields a
        // submission consists of, and nothing else, even if the request class
        // ever grows a seventh.
        $result = $this->submissions->submitEncodedEntry(
            [
                'document_type' => (string) $validated['document_type'],
                'to_for'        => (string) $validated['to_for'],
                'subject'       => (string) $validated['subject'],
                'date_issued'   => (string) $validated['date_issued'],
                'remarks'       => $validated['remarks'] ?? null,
                'submitted_by'  => (string) $validated['submitted_by'],
            ],
            $request->file('document_file'),
        );

        return to_route('document-submission.received')->with('submission', [
            'workflow'      => 'encoded',
            'document_code' => $result['document']->document_code,
            'series_label'  => $result['series_label'],
            'qr_url'        => $result['document']->qrDisplayUrl(),
            'file_name'     => $result['file_original_name'] ?? null,

            // A file that failed to store does not undo the entry: the division
            // is told, and can finish it through the Upload workflow.
            'file_warning' => $result['file_warning'] ?? null,
        ]);
    }

    /**
     * "Upload Document" step one: find the entry encoded earlier.
     *
     * Redirects back with the matches flashed rather than returning them as a
     * body, so the result lives for exactly one render and the page stays an
     * ordinary Inertia page rather than a JSON endpoint with its own client.
     */
    public function lookup(LookupPendingDocumentRequest $request): RedirectResponse
    {
        $documentType = (string) $request->validated('document_type');
        $sequenceNo   = (int) $request->validated('sequence_no');

        $matches = $this->submissions->findPendingMatches($documentType, $sequenceNo);

        if ($matches->isEmpty()) {
            return back()->withErrors([
                'sequence_no' => "No entry awaiting a file was found for \"{$documentType}\" No. {$sequenceNo}. "
                    . 'Encode it first under "Encode a document", or check the number — it may already have a '
                    . 'file attached, or have been handled by HRD.',
            ])->withInput();
        }

        return back()->with('lookup', [
            'document_type' => $documentType,
            'sequence_no'   => $sequenceNo,

            // Usually one. More than one only when the same number was
            // legitimately used in different series YEARS, which is why the year
            // is shown and the submitter picks.
            'matches' => $matches->map(fn (HrdDocument $doc) => $this->presentMatch($doc))->all(),
        ]);
    }

    /** "Upload Document" step two: attach the signed file to that entry. */
    public function upload(UploadSignedDocumentRequest $request): RedirectResponse
    {
        $result = $this->submissions->attachSignedFile(
            (int) $request->validated('document_id'),
            (string) $request->validated('document_type'),
            (int) $request->validated('sequence_no'),
            $request->file('document_file'),
        );

        if ($result['status'] !== 'success') {
            // On document_id, since every refusal here means "that entry is not
            // a valid target", which is what the submitter must look up again.
            return back()->withErrors([
                'document_id' => $result['message'] ?? 'That entry could not be found. Please look it up again.',
            ])->withInput();
        }

        $document = $result['document'] ?? null;

        // A success result always carries its document. Asserted rather than
        // assumed: this is a public route, and a future change to the service
        // should surface as a server error rather than as a fatal on a null.
        abort_if(! $document instanceof HrdDocument, 500);

        return to_route('document-submission.received')->with('submission', [
            'workflow'      => 'uploaded',
            'document_code' => $document->document_code,
            'series_label'  => $document->seriesLabel(),
            'qr_url'        => $document->qrDisplayUrl(),
            'file_name'     => $result['file_original_name'] ?? null,
            'file_warning'  => null,
        ]);
    }

    /**
     * The receipt.
     *
     * Reads flashed session data only — it never looks a submission up — so a
     * reload or a shared link shows nothing about any document. Same shape as
     * the registration confirmation.
     */
    public function received(): Response|RedirectResponse
    {
        $submission = session('submission');

        if ($submission === null) {
            return to_route('document-submission.create');
        }

        return Inertia::render('public/SubmitDocumentReceived', [
            'submission' => $submission,
        ]);
    }

    /**
     * What a lookup may disclose about a pending entry.
     *
     * Explicit and short. This route is gated only by a shared passphrase, so
     * everything listed here is readable by anyone holding that code: the
     * content fields the submitting division typed in themselves, and nothing
     * else. Never token_hash, never the audit log, never a file path.
     *
     * @return array<string, mixed>
     */
    private function presentMatch(HrdDocument $doc): array
    {
        return [
            'id'            => $doc->id,
            'document_type' => $doc->document_type,
            'series_year'   => $doc->series_year,
            'sequence_no'   => $doc->sequence_no,
            'series_label'  => $doc->seriesLabel(),
            'to_for'        => $doc->to_for,
            'subject'       => $doc->subject,
            'date_issued'   => $doc->date_issued?->toDateString(),
            'submitted_by'  => $doc->created_by,
            'remarks'       => $doc->remarks,
        ];
    }
}
