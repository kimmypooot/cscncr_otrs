<?php

namespace App\Services;

use App\Exceptions\SequenceNumberTakenException;
use App\Models\HrdDocument;
use App\Models\HrdDocumentAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shared logic for the Document Management & Authenticity Verification module.
 *
 * Port of the legacy root-level DocumentService.php. Like its predecessor it is
 * used by BOTH sides of the feature — the authenticated admin screens and the
 * public, unauthenticated verification page — because that is what keeps the
 * token and status rules identical between "what HRD sees" and "what the public
 * sees". Two copies of these rules would drift, and the direction they drift in
 * is a document appearing verified when it is not.
 *
 * Differences from the legacy class, all deliberate:
 *   - instance methods, resolved from the container, instead of statics taking
 *     a PDO; the connection comes from Laravel's config
 *   - Eloquent instead of hand-written SQL, except where a row lock is needed
 *   - request-derived values (IP, user agent) are taken from the injected
 *     Request rather than read out of $_SERVER
 *
 * The RULES themselves are unchanged, and must stay unchanged while the legacy
 * module still serves the same tables.
 */
class DocumentService
{
    /**
     * Starting points for auto-assigned series numbers, keyed by document type
     * then series year.
     *
     * One past the last number the office's physical logbook had already
     * reached for that series when the module went live, so the first Regional
     * Office Order created here in 2026 is numbered 431, not 1 — otherwise the
     * system would reissue numbers that already exist on paper.
     *
     * Only auto-assignment is floored. A manually-typed sequence number is
     * never floored, because the reason to type one is usually to backfill a
     * historical record below the floor.
     */
    private const SEQUENCE_FLOORS = [
        'Regional Office Order No.' => [2026 => 430],
        'CSC NCR Memo No.'          => [2026 => 486],
    ];

    /** 5MB. Submitters are asked to compress a scan before attaching it. */
    public const MAX_FILE_BYTES = 5 * 1024 * 1024;

    /**
     * Extension AND real (finfo-detected) MIME type must BOTH match.
     *
     * Either check alone is defeated trivially: a .php renamed to .jpg passes an
     * extension check, and a genuine JPEG renamed to .php passes a content
     * check. Requiring the pair to agree is what makes the allowlist mean
     * anything. Same shape as the legacy DocumentService constant of this name.
     */
    public const ALLOWED_FILE_MIME_BY_EXT = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    ];

    // =========================================================================
    // TOKEN / CODE
    // =========================================================================

    /**
     * A fresh 256-bit verification token.
     *
     * Only the SHA-256 hash of this is ever stored. The raw value is shown to
     * the HRD user exactly once, embedded in the QR, and is never persisted
     * anywhere — matching exclusive_registrations.token_hash. It is random,
     * never derived from the row's id or any document content, so possessing
     * one document's token tells you nothing about another's.
     */
    public function generateRawToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /**
     * Human-readable control number, e.g. "CSC NCR-2026-0123".
     *
     * Derived from the row's own auto-increment id, so it is unique with no
     * retry-on-collision loop. This is NOT the verification credential: it is
     * safe to print, safe to show publicly, and is never accepted as a lookup
     * key — only the random token is.
     */
    public function buildDocumentCode(int $id, ?string $dateIssued = null): string
    {
        $year = $dateIssued ? CarbonImmutable::parse($dateIssued)->year : (int) date('Y');

        return sprintf('CSC NCR-%d-%04d', $year, $id);
    }

    public function verifyUrl(string $rawToken): string
    {
        // Printed on paper, so it must be the permanent address, not where this app is mounted today.
        return rtrim(config('otrs.legacy_base_url'), '/') . '/verify/' . $rawToken;
    }

    // =========================================================================
    // LOOKUP
    // =========================================================================

    /**
     * Resolves a raw token from the /verify/{token} URL to its document.
     *
     * This is the ONLY lookup path public code may use. It never queries by id,
     * document_code, or anything else guessable, so there is no way to
     * enumerate into another document by trying small integers or predictable
     * codes. A malformed token never reaches the database at all.
     */
    public function findByToken(string $rawToken): ?HrdDocument
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return null;
        }

        return HrdDocument::query()
            ->notDeleted()
            ->where('token_hash', $this->hashToken($rawToken))
            ->first();
    }

    public function findById(int $id): ?HrdDocument
    {
        return HrdDocument::query()->notDeleted()->whereKey($id)->first();
    }

    // =========================================================================
    // SERIES NUMBERING
    // =========================================================================

    /**
     * Allocates the next official series number for a document type in a year.
     *
     * MUST be called inside a transaction the caller controls, and this must be
     * the first statement touching hrd_documents for that (type, year) pair in
     * it. The `FOR UPDATE` row lock — or, when no row exists yet for the
     * series, InnoDB's gap lock on the uniq_series index — is what actually
     * stops two concurrent creations from being handed the same number. The
     * uniq_series unique index is the second layer if that lock is ever
     * bypassed; it is not the primary defence.
     */
    public function nextSequenceNumber(string $documentType, int $seriesYear): int
    {
        $maxNo = (int) DB::table('hrd_documents')
            ->where('document_type', $documentType)
            ->where('series_year', $seriesYear)
            ->lockForUpdate()
            ->max('sequence_no');

        $floor = self::SEQUENCE_FLOORS[$documentType][$seriesYear] ?? 0;

        return max($maxNo, $floor) + 1;
    }

    /**
     * Whether (type, year, number) is already used by a row other than
     * $excludeId.
     *
     * HRD may set a series number by hand — to match the paper logbook, to
     * backfill a historical record, or to correct a bad auto-assignment — so
     * this path is not locked to "the next free number". This check exists to
     * produce a friendly error instead of a raw duplicate-key failure; the
     * uniq_series constraint remains the actual guarantee.
     */
    public function sequenceNumberTaken(
        string $documentType,
        int $seriesYear,
        int $sequenceNo,
        ?int $excludeId = null,
    ): bool {
        return HrdDocument::query()
            ->notDeleted()
            ->where('document_type', $documentType)
            ->where('series_year', $seriesYear)
            ->where('sequence_no', $sequenceNo)
            ->when($excludeId !== null, fn ($q) => $q->whereKeyNot($excludeId))
            ->exists();
    }

    /**
     * Already-encoded documents still waiting on a signed file.
     *
     * Backs the public "Upload Document" flow: a division that already encoded
     * a document's metadata returns later to attach the signed file,
     * identifying it by type + series number rather than retyping everything.
     *
     * Usually one row. More than one only when the same sequence number was
     * legitimately reused across different series years (a number is unique
     * only WITHIN a year), in which case the caller asks the submitter to pick
     * by date rather than guessing. An ACTIVE/ARCHIVED/REVOKED document, or one
     * that already has a file, is excluded — not a valid target for this flow.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, HrdDocument>
     */
    public function findPendingEncodedEntries(string $documentType, int $sequenceNo)
    {
        return HrdDocument::query()
            ->notDeleted()
            ->where('document_type', $documentType)
            ->where('sequence_no', $sequenceNo)
            ->where('status', 'DRAFT')
            ->where('submission_method', 'ENCODED')
            ->whereNull('file_path')
            ->orderByDesc('series_year')
            ->get();
    }

    // =========================================================================
    // CREATION
    // =========================================================================

    /**
     * Creates a document together with its verification identity.
     *
     * The row, its document_code, its token and its QR all come into existence
     * in one transaction. A document is never left existing-but-unverifiable or
     * verifiable-but-nonexistent, which is the whole point of doing this here
     * rather than in a controller.
     *
     * Order matters and is not incidental:
     *   1. Allocate the series number FIRST, so nextSequenceNumber()'s
     *      SELECT ... FOR UPDATE is the first statement touching hrd_documents
     *      for this (type, year) pair. That lock is what serialises concurrent
     *      creations; uniq_series is only the backstop.
     *   2. INSERT, to get the auto-increment id that document_code derives from.
     *   3. Render the QR and write back code/hash/qr_path.
     *
     * Returns the document plus the RAW token, which the caller must surface
     * exactly once and never store. Only its hash is persisted.
     *
     * @param  array<string, mixed>  $attributes
     * @param  string|null  $origin  Prepended to the CREATED audit entry's
     *                               detail. The public intake passes one so the
     *                               entry itself says the row arrived from an
     *                               unauthenticated page rather than from an
     *                               HRD admin — with no session there is no
     *                               actor to infer that from, and HRD must be
     *                               able to tell the two apart when reviewing.
     * @return array{document: HrdDocument, raw_token: string, verify_url: string}
     */
    public function create(array $attributes, ?string $actor, ?string $origin = null): array
    {
        $documentType = $attributes['document_type'];
        $dateIssued   = $attributes['date_issued'];
        $seriesYear   = (int) date('Y', strtotime($dateIssued));

        // Only DRAFT and ACTIVE are meaningful starting states. ARCHIVED and
        // REVOKED are transitions a document reaches later, never where it begins.
        $status = in_array($attributes['status'] ?? 'ACTIVE', ['DRAFT', 'ACTIVE'], true)
            ? $attributes['status']
            : 'ACTIVE';

        return DB::transaction(function () use ($attributes, $actor, $origin, $documentType, $dateIssued, $seriesYear, $status) {
            $override = $attributes['sequence_no'] ?? null;

            if ($override !== null) {
                if ($this->sequenceNumberTaken($documentType, $seriesYear, (int) $override)) {
                    throw new SequenceNumberTakenException(
                        "Sequence number {$override} is already used by another {$documentType} document in {$seriesYear}."
                    );
                }
                $sequenceNo = (int) $override;
            } else {
                $sequenceNo = $this->nextSequenceNumber($documentType, $seriesYear);
            }

            $document = HrdDocument::create([
                'document_type' => $documentType,
                'series_year'   => $seriesYear,
                'sequence_no'   => $sequenceNo,
                'to_for'        => $attributes['to_for'],
                'subject'       => $attributes['subject'],
                'date_issued'   => $dateIssued,
                'remarks'       => ($attributes['remarks'] ?? '') !== '' ? $attributes['remarks'] : null,
                'status'        => $status,
                'created_by'    => $actor,

                // How the FILE arrived, not who created the row. The column
                // defaults to ENCODED anyway; written explicitly so a later
                // change to that default cannot silently relabel every
                // document the public intake creates.
                'submission_method' => $attributes['submission_method'] ?? 'ENCODED',
            ]);

            $rawToken     = $this->generateRawToken();
            $documentCode = $this->buildDocumentCode($document->id, $dateIssued);
            $verifyUrl    = $this->verifyUrl($rawToken);

            $document->update([
                'document_code'   => $documentCode,
                'token_hash'      => $this->hashToken($rawToken),
                'qr_path'         => app(QrCodeService::class)->generate($documentCode, $verifyUrl),
                'qr_generated_at' => now(),
            ]);

            $this->logAudit(
                $document->id,
                'CREATED',
                $actor,
                $origin !== null ? "{$origin} Status: {$status}" : "Status: {$status}",
                false,
            );
            $this->logAudit($document->id, 'QR_GENERATED', $actor, null, false);

            return [
                'document'   => $document->refresh(),
                'raw_token'  => $rawToken,
                'verify_url' => $verifyUrl,
            ];
        });
    }

    /**
     * Replaces a document's verification token and QR code.
     *
     * A rotation, not a re-render: only the hash of the old token is stored, so
     * it cannot be drawn again. Every printed copy of the old QR stops working.
     * The file is written last, so a failed write rolls the old token back.
     *
     * @return array{raw_token: string, verify_url: string}
     */
    public function regenerateQr(HrdDocument $document, ?string $actor): array
    {
        $rawToken  = $this->generateRawToken();
        $verifyUrl = $this->verifyUrl($rawToken);

        DB::transaction(function () use ($document, $rawToken, $verifyUrl): void {
            $document->update([
                'token_hash'      => $this->hashToken($rawToken),
                'qr_generated_at' => now(),
            ]);
            $document->update([
                'qr_path' => app(QrCodeService::class)->generate((string) $document->document_code, $verifyUrl),
            ]);
        });

        $this->logAudit($document->id, 'QR_REGENERATED', $actor, 'Verification token replaced', false);

        return ['raw_token' => $rawToken, 'verify_url' => $verifyUrl];
    }

    /**
     * Applies an edit.
     *
     * document_type and date_issued are NOT editable: together they pick the
     * numbering series, and changing either after the fact would move a
     * document between series or re-year it, orphaning its allocated number.
     * sequence_no alone stays editable, and a genuine change to it gets its own
     * SEQUENCE_CHANGED audit row so the series history stays readable.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(HrdDocument $document, array $attributes, ?string $actor): void
    {
        $sequenceNo      = (int) $attributes['sequence_no'];
        $sequenceChanged = $sequenceNo !== (int) $document->sequence_no;

        if ($sequenceChanged && $this->sequenceNumberTaken(
            $document->document_type,
            (int) $document->series_year,
            $sequenceNo,
            $document->id,
        )) {
            throw new SequenceNumberTakenException(
                "Sequence number {$sequenceNo} is already used by another {$document->document_type} document in {$document->series_year}."
            );
        }

        $previous = $document->sequence_no;

        $document->update([
            'to_for'      => $attributes['to_for'],
            'subject'     => $attributes['subject'],
            'sequence_no' => $sequenceNo,
            'remarks'     => ($attributes['remarks'] ?? '') !== '' ? $attributes['remarks'] : null,
            'updated_by'  => $actor,
        ]);

        $this->logAudit($document->id, 'UPDATED', $actor, null, false);

        if ($sequenceChanged) {
            $this->logAudit(
                $document->id,
                'SEQUENCE_CHANGED',
                $actor,
                "From {$previous} to {$sequenceNo}",
                false,
            );
        }
    }

    // =========================================================================
    // ATTACHED FILE
    // =========================================================================

    /**
     * Strips the characters that must never reach a filename on disk.
     *
     * Path separators and traversal are the point: '/' and '\' become '-', so a
     * submitted name of "../../.env" cannot climb out of the document's folder.
     * SecureStorage's realpath containment check is the second layer, not the
     * first. Ported character-for-character from the legacy method of the same
     * name, because both applications write into the same directory and a name
     * cleaned one way here and another way there would not resolve.
     */
    public function cleanFileName(string $name): string
    {
        $name = htmlspecialchars_decode($name, ENT_QUOTES);
        $name = preg_replace('#[\\\\/:*?"<>|]#', '-', $name) ?? '';
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';

        return rtrim(trim($name), '.') ?: 'file';
    }

    /**
     * Whether an upload's extension and its real content type agree, and are
     * both on the allowlist.
     *
     * finfo reads the file's own bytes rather than trusting the browser's
     * Content-Type header, which the client chooses and can simply lie about.
     */
    public function isAllowedFileUpload(string $realPath, string $originalName): bool
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! isset(self::ALLOWED_FILE_MIME_BY_EXT[$ext])) {
            return false;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? finfo_file($finfo, $realPath) : false;

        if ($finfo) {
            finfo_close($finfo);
        }

        return $mime === self::ALLOWED_FILE_MIME_BY_EXT[$ext];
    }

    /**
     * Validates and stores one document's attached file.
     *
     * The SHARED attachment path: the authenticated HRD form and the public
     * intake both go through here, exactly as both legacy callers went through
     * DocumentService::attachUploadedFile(). A second implementation for the
     * public side is how an unauthenticated endpoint ends up with a weaker
     * upload check than the admin one.
     *
     * Bytes land OUTSIDE the web root, under secure_storage/hrd_documents/,
     * so no URL reaches them — the only read path is an authenticated endpoint.
     *
     * Returns a result array rather than throwing for an ordinary validation
     * failure, so a caller can surface the message without wrapping this in a
     * try/catch of its own. A storage failure is reported the same way.
     *
     * @return array{status: string, message?: string, file_original_name?: string, file_size?: int}
     */
    public function attachUploadedFile(HrdDocument $document, UploadedFile $file, ?string $actor): array
    {
        if (! $file->isValid()) {
            return ['status' => 'error', 'message' => 'File upload error.'];
        }

        // Size before content type, so an oversized file is reported as
        // oversized instead of as the wrong type.
        $size = (int) $file->getSize();

        if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
            return ['status' => 'error', 'message' => 'File is too large (max 5MB). Please compress it first.'];
        }

        if (! $this->isAllowedFileUpload((string) $file->getRealPath(), (string) $file->getClientOriginalName())) {
            return ['status' => 'error', 'message' => 'Invalid file type. Only PDF, JPG, and PNG are allowed.'];
        }

        // The folder is named after document_code, which is assigned in the same
        // transaction as the row. Without one there is nowhere stable to put the
        // bytes.
        if (($document->document_code ?? '') === '') {
            return ['status' => 'error', 'message' => 'This document has no verification identity yet.'];
        }

        $safeName = $this->cleanFileName((string) $file->getClientOriginalName());
        $dbDir    = 'documents/' . $document->document_code . '/';
        $realDir  = SecureStorage::writeTargetForDocumentFile($dbDir);
        $previous = $document->file_path;

        try {
            $file->move($realDir, $safeName);
        } catch (Throwable $e) {
            Log::error('[DocumentService::attachUploadedFile] move failed for document '
                . $document->id . ': ' . $e->getMessage());

            return ['status' => 'error', 'message' => 'Failed to store the uploaded file.'];
        }

        // Replacing an existing file: drop the old bytes only now that the new
        // ones are safely on disk, so a failed upload never destroys a working
        // attachment.
        if (! empty($previous) && $previous !== $dbDir . $safeName) {
            SecureStorage::deleteDocumentFile($previous);
        }

        $document->update([
            'file_path'          => $dbDir . $safeName,
            'file_original_name' => $safeName,
            'file_mime'          => self::ALLOWED_FILE_MIME_BY_EXT[strtolower(pathinfo($safeName, PATHINFO_EXTENSION))],
            'file_size'          => $size,
            'updated_by'         => $actor,
        ]);

        $this->logAudit(
            $document->id,
            empty($previous) ? 'FILE_UPLOADED' : 'FILE_REPLACED',
            $actor,
            $safeName,
            false,
        );

        return ['status' => 'success', 'file_original_name' => $safeName, 'file_size' => $size];
    }

    // =========================================================================
    // AUDIT LOG
    // =========================================================================

    /**
     * Writes one audit entry.
     *
     * Fails open, exactly like the legacy implementation: audit logging must
     * never block or crash the action it is recording. A failure here is logged
     * to the application log and swallowed.
     *
     * @param  string|null  $actor  HRD username, or null for an
     *                              unauthenticated verification hit.
     * @param  bool  $includeRequest  Attach IP/user agent — on for VERIFY_*
     *                                events and admin lifecycle actions,
     *                                off for routine bookkeeping.
     */
    public function logAudit(
        ?int $documentId,
        string $action,
        ?string $actor,
        ?string $detail = null,
        bool $includeRequest = true,
        ?Request $request = null,
    ): void {
        try {
            $request ??= request();

            HrdDocumentAuditLog::create([
                'document_id' => $documentId,
                'action'      => $action,
                'actor'       => $actor,
                'detail'      => $detail !== null ? mb_substr($detail, 0, 500) : null,
                'ip_address'  => $includeRequest ? $request->ip() : null,
                'user_agent'  => $includeRequest
                    ? mb_substr((string) $request->userAgent(), 0, 255)
                    : null,
            ]);
        } catch (Throwable $e) {
            Log::error('[DocumentService::logAudit] ' . $e->getMessage());
        }
    }

    /** @return Collection<int, HrdDocumentAuditLog> */
    public function fetchAuditLog(int $documentId, int $limit = 100)
    {
        return HrdDocumentAuditLog::query()
            ->where('document_id', $documentId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    // =========================================================================
    // STATISTICS
    // =========================================================================

    /**
     * Per-document verification counters, shown on the admin details view.
     *
     * @return array{total_verifications: int, last_verified_at: string|null}
     */
    public function verificationStats(int $documentId): array
    {
        $row = HrdDocumentAuditLog::query()
            ->where('document_id', $documentId)
            ->where('action', 'VERIFY_SUCCESS')
            ->selectRaw('COUNT(*) AS total, MAX(created_at) AS last_verified')
            ->first();

        return [
            'total_verifications' => (int) ($row->total ?? 0),
            'last_verified_at'    => $row->last_verified ?? null,
        ];
    }

    /**
     * System-wide tiles for the admin dashboard.
     *
     * These counts GROUP BY the raw stored `status` column. The index screen's
     * per-tab counts are computed client-side from each row's effective status
     * instead — the two would disagree the moment a status is ever computed
     * rather than stored, so do not swap one for the other.
     *
     * @return array<string, int>
     */
    public function systemStats(): array
    {
        $counts = ['DRAFT' => 0, 'ACTIVE' => 0, 'ARCHIVED' => 0, 'REVOKED' => 0];

        HrdDocument::query()
            ->notDeleted()
            ->toBase()
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->get()
            ->each(function ($row) use (&$counts) {
                if (array_key_exists($row->status, $counts)) {
                    $counts[$row->status] = (int) $row->c;
                }
            });

        $verifyCount = fn (string $action, bool $todayOnly) => (int) HrdDocumentAuditLog::query()
            ->where('action', $action)
            ->when($todayOnly, fn ($q) => $q->whereDate('created_at', now()->toDateString()))
            ->count();

        return [
            'total_documents'        => array_sum($counts),
            'draft'                  => $counts['DRAFT'],
            'active'                 => $counts['ACTIVE'],
            'archived'               => $counts['ARCHIVED'],
            'revoked'                => $counts['REVOKED'],
            'verifications_today'    => $verifyCount('VERIFY_SUCCESS', true),
            'invalid_attempts_today' => $verifyCount('VERIFY_NOT_FOUND', true),
            'total_verifications'    => $verifyCount('VERIFY_SUCCESS', false),
        ];
    }

    /** @return Collection<int, HrdDocumentAuditLog> */
    public function recentVerificationActivity(int $limit = 15)
    {
        return HrdDocumentAuditLog::query()
            ->join('hrd_documents as d', 'd.id', '=', 'hrd_document_audit_log.document_id')
            ->where('hrd_document_audit_log.action', 'VERIFY_SUCCESS')
            ->orderByDesc('hrd_document_audit_log.created_at')
            ->orderByDesc('hrd_document_audit_log.id')
            ->limit($limit)
            ->get([
                'hrd_document_audit_log.action',
                'hrd_document_audit_log.created_at',
                'd.document_code', 'd.document_type', 'd.series_year',
                'd.sequence_no', 'd.subject', 'd.status',
            ]);
    }
}
