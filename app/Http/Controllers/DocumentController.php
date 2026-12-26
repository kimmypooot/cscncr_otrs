<?php

namespace App\Http\Controllers;

use App\Exceptions\SequenceNumberTakenException;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\UpdateDocumentRequest;
use App\Models\HrdDocument;
use App\Services\AuditLog;
use App\Services\DocumentService;
use App\Services\SecureStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Authenticated HRD screens for the Document Management module.
 *
 * Read-side only so far: listing and details. The create/edit/lifecycle
 * endpoints still live in the legacy admin/hrd/ tree and continue to serve the
 * same tables, so a document created there shows up here immediately.
 */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $documents) {}

    /**
     * The repository list.
     *
     * Every document is sent to the client in one payload and the status tabs
     * filter client-side, which is what the legacy screen does and what lets
     * each tab show a live count. That is sound at ~566 rows; it is not sound
     * at 50,000. When this table outgrows it, move filtering server-side and
     * take the per-tab counts from a GROUP BY — but note those counts come from
     * the raw stored `status` column and will disagree with a computed
     * effective status, which is the reason they are not used today.
     */
    public function index(Request $request): Response
    {
        $documents = HrdDocument::query()
            ->notDeleted()
            ->orderByDesc('date_issued')
            ->orderByDesc('id')
            ->get()
            ->map(fn (HrdDocument $doc) => $this->presentRow($doc));

        return Inertia::render('documents/Index', [
            'documents' => $documents,
            'stats'     => $this->documents->systemStats(),
            'filters'   => [
                'documentTypes' => HrdDocument::ALLOWED_DOCUMENT_TYPES,
                'statuses'      => HrdDocument::ALLOWED_STATUSES,
            ],
        ]);
    }

    /**
     * One document, with its audit trail and verification counters.
     *
     * Route-model-bound by id, which is safe here precisely because this route
     * is behind auth. The public page must never resolve a document this way —
     * see VerificationController.
     */
    public function show(HrdDocument $document): Response
    {
        abort_if($document->deleted_at !== null, 404);

        // These times are written by the database, in its own time zone.
        $offset = AuditLog::clockOffset();
        $stats = $this->documents->verificationStats($document->id);

        return Inertia::render('documents/Show', [
            'document' => array_merge($this->presentRow($document), [
                'remarks'            => $document->remarks,
                'revoke_reason'      => $document->revoke_reason,
                'issuing_office'     => $document->issuing_office,
                'issuing_unit'       => $document->issuing_unit,
                'created_by'         => $document->created_by,
                'updated_by'         => $document->updated_by,
                'file_original_name' => $document->file_original_name,
                'file_size'          => $document->file_size,
                'submission_method'  => $document->submission_method,
            ]),
            'auditLog' => $this->documents->fetchAuditLog($document->id)->map(fn ($entry) => [
                'id'         => $entry->id,
                'action'     => $entry->action,
                'actor'      => $entry->actor,
                'detail'     => $entry->detail,
                'ip_address' => $entry->ip_address,
                'created_at' => $entry->created_at?->subMinutes($offset)->toIso8601String(),
            ]),
            'verificationStats' => [
                ...$stats,
                'last_verified_at' => $stats['last_verified_at']
                    ? CarbonImmutable::parse($stats['last_verified_at'])->subMinutes($offset)->toIso8601String()
                    : null,
            ],

            // Present exactly once, immediately after creation. Null on every
            // later visit — only the hash is stored, so it cannot be recovered.
            'oneTimeToken' => session('raw_token'),
            'verifyUrl'    => session('verify_url'),
        ]);
    }

    /** The create form, pre-filled with the next free number for the default type. */
    public function create(): Response
    {
        return Inertia::render('documents/Form', [
            'document'      => null,
            'documentTypes' => HrdDocument::ALLOWED_DOCUMENT_TYPES,
            'nextSequence'  => $this->nextSequenceSuggestions(),
        ]);
    }

    /**
     * Creates the document, its token, its code and its QR in one transaction.
     *
     * The raw token comes back exactly once, flashed to the session so the next
     * page can display it. It is never stored and cannot be retrieved again —
     * only its hash is persisted.
     */
    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        try {
            $result = $this->documents->create($request->validated(), $this->actor($request));
        } catch (SequenceNumberTakenException $e) {
            // A field-level error, so the user knows which input to change.
            throw ValidationException::withMessages(['sequence_no' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document created.']);

        // The raw token goes through the session rather than the URL: it is a
        // credential, and a URL would land it in browser history, the Referer
        // header and any proxy log in between. show() reads it once and it is
        // gone on the next request.
        return redirect()
            ->route('documents.show', $result['document'])
            ->with('raw_token', $result['raw_token'])
            ->with('verify_url', $result['verify_url']);
    }

    public function edit(HrdDocument $document): Response
    {
        abort_if($document->deleted_at !== null, 404);

        return Inertia::render('documents/Form', [
            'document' => [
                'id'            => $document->id,
                'document_type' => $document->document_type,
                'series_year'   => $document->series_year,
                'sequence_no'   => $document->sequence_no,
                'to_for'        => $document->to_for,
                'subject'       => $document->subject,
                'date_issued'   => $document->date_issued?->toDateString(),
                'remarks'       => $document->remarks,
                'status'        => $document->status,
            ],
            'documentTypes' => HrdDocument::ALLOWED_DOCUMENT_TYPES,
            'nextSequence'  => [],
        ]);
    }

    public function update(UpdateDocumentRequest $request, HrdDocument $document): RedirectResponse
    {
        abort_if($document->deleted_at !== null, 404);

        try {
            $this->documents->update($document, $request->validated(), $this->actor($request));
        } catch (SequenceNumberTakenException $e) {
            throw ValidationException::withMessages(['sequence_no' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document updated.']);

        return redirect()->route('documents.show', $document);
    }

    /** The attached file. HRD only, and the only way to reach it: the public page never offers it. */
    public function file(Request $request, HrdDocument $document): BinaryFileResponse
    {
        abort_if($document->deleted_at !== null, 404);

        $path = SecureStorage::resolveDocumentFilePath($document->file_path);
        abort_if($path === null, 404, 'That file is no longer available.');

        $this->documents->logAudit($document->id, 'FILE_DOWNLOADED', $this->actor($request), $document->file_original_name);

        $response = response()->file($path, [
            'Content-Type'           => SecureStorage::mimeTypeFor($path),
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // file() marks its response public, and this site sits behind a CDN.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function regenerateQr(Request $request, HrdDocument $document): RedirectResponse
    {
        abort_if($document->deleted_at !== null || ! $document->document_code || ! $document->token_hash, 404);

        $result = $this->documents->regenerateQr($document, $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'QR code replaced. The previous QR code and link no longer work.']);

        // Flashed, as in store(): the link is shown once.
        return redirect()
            ->route('documents.show', $document)
            ->with('raw_token', $result['raw_token'])
            ->with('verify_url', $result['verify_url']);
    }

    /**
     * Next free number per document type for the current year, so the create
     * form can suggest one as the user switches type.
     *
     * A suggestion only — read outside any transaction, so by the time a
     * creation commits the real allocation may differ. The authoritative
     * allocation happens under a row lock inside DocumentService::create().
     *
     * @return array<string, int>
     */
    private function nextSequenceSuggestions(): array
    {
        $year = (int) date('Y');

        return collect(HrdDocument::ALLOWED_DOCUMENT_TYPES)
            ->mapWithKeys(fn (string $type) => [
                $type => $this->documents->nextSequenceNumber($type, $year),
            ])
            ->all();
    }

    private function actor(Request $request): ?string
    {
        return $request->user()?->username;
    }

    /**
     * The shape the frontend consumes.
     *
     * Built explicitly rather than handing over the model, so a column added to
     * the legacy table later cannot silently become a public prop. token_hash
     * is additionally $hidden on the model — belt and braces, since leaking it
     * would hand someone a verifiable identity they were never issued.
     *
     * @return array<string, mixed>
     */
    private function presentRow(HrdDocument $doc): array
    {
        return [
            'id'               => $doc->id,
            'document_code'    => $doc->document_code,
            'document_type'    => $doc->document_type,
            'series_label'     => $doc->seriesLabel(),
            'series_year'      => $doc->series_year,
            'sequence_no'      => $doc->sequence_no,
            'to_for'           => $doc->to_for,
            'subject'          => $doc->subject,
            'date_issued'      => $doc->date_issued?->toDateString(),
            'status'           => $doc->status,
            'effective_status' => $doc->effectiveStatus(),
            'has_file'         => $doc->file_path !== null,
            'is_external'      => $doc->isExternalSubmission(),
            'qr_url'           => $doc->qrDisplayUrl(),
            'created_at'       => $doc->created_at?->toIso8601String(),
        ];
    }
}
