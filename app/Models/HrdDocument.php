<?php

namespace App\Models;

use App\Services\DocumentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A row of the outgoing-document control log.
 *
 * This maps onto `hrd_documents`, a table owned by the LEGACY app
 * (../migrations/2026-09-03_hrd_documents*.sql). Laravel does not migrate it:
 * schema changes still go through those .sql files until the legacy Document
 * module is deleted. Hence the explicit $table, the non-standard column names
 * left as they are, and no $fillable guessing.
 *
 * @see DocumentService for the rules that operate on it.
 *
 * @property int $id
 * @property string|null $document_code
 * @property string|null $token_hash
 * @property string $document_type
 * @property int|null $series_year
 * @property int|null $sequence_no
 * @property string $to_for
 * @property string $subject
 * @property CarbonImmutable|null $date_issued
 * @property string $issuing_office
 * @property string $issuing_unit
 * @property string $status
 * @property string $submission_method
 * @property string|null $expires_at
 * @property string|null $remarks
 * @property string|null $revoke_reason
 * @property string|null $qr_path
 * @property CarbonImmutable|null $qr_generated_at
 * @property string|null $file_path
 * @property string|null $file_original_name
 * @property string|null $file_mime
 * @property int|null $file_size
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property string|null $activated_by
 * @property CarbonImmutable|null $activated_at
 * @property string|null $archived_by
 * @property CarbonImmutable|null $archived_at
 * @property string|null $revoked_by
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $restored_by
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class HrdDocument extends Model
{
    protected $table = 'hrd_documents';

    /**
     * The legacy table has created_at/updated_at with MySQL-side
     * DEFAULT CURRENT_TIMESTAMP ON UPDATE, so Eloquent's own timestamp
     * handling is compatible and left on.
     */
    public $timestamps = true;

    /**
     * Statuses an HRD admin may explicitly set.
     *
     * Kept in sync with the legacy DocumentService::ALLOWED_STATUSES. The
     * column is a plain VARCHAR rather than an ENUM, matching every other
     * status column in this schema.
     */
    public const ALLOWED_STATUSES = ['DRAFT', 'ACTIVE', 'ARCHIVED', 'REVOKED'];

    /**
     * Closed set of document types, each its own numbering series.
     *
     * Deliberately a fixed list, not free text: a typo or variant spelling
     * would silently start a second, orphaned series for what should be one
     * continuous run of numbers.
     *
     * NOTE: this is the set the live legacy DocumentService.php actually
     * carries. The legacy CLAUDE.md still documents four types including
     * "HRD Memo No." and "PSED Memo No."; the code is ahead of the docs and
     * the code is what production uses.
     */
    public const ALLOWED_DOCUMENT_TYPES = [
        'Regional Office Order No.',
        'CSC NCR Memo No.',
        'Other HRD Document',
    ];

    /** How a document's FILE came to be attached — not who created the row. */
    public const ALLOWED_SUBMISSION_METHODS = ['ENCODED', 'UPLOADED'];

    /**
     * Divisions that may submit through the public encode-document form.
     * A `created_by` matching one of these marks an external submission.
     */
    public const ALLOWED_SUBMITTER_DIVISIONS = [
        'Office of the Regional Director',
        'Office of the Assistant Regional Director',
        'Legal Services Division',
        'Management Services Division',
        'Public Assistance and Liaison Division',
        'Examination Services Division',
        'Policies and Systems Evaluation Division',
        'CSC Field Office',
    ];

    protected $fillable = [
        'document_code', 'token_hash', 'document_type', 'series_year', 'sequence_no',
        'to_for', 'subject', 'date_issued', 'issuing_office', 'issuing_unit',
        'status', 'submission_method', 'remarks', 'revoke_reason',
        'qr_path', 'qr_generated_at',
        'file_path', 'file_original_name', 'file_mime', 'file_size',
        'created_by', 'updated_by',
        'activated_by', 'activated_at', 'archived_by', 'archived_at',
        'revoked_by', 'revoked_at', 'restored_by', 'restored_at',
        // Fillable so the soft-delete path works at all. Hard delete is
        // restricted to DRAFT rows; anything that ever reached ACTIVE can only
        // be archived or revoked, so that a printed document's verification
        // history can never be erased out from under it.
        'deleted_at',
    ];

    /**
     * token_hash is hidden everywhere by default. It is never needed by any
     * view — verification resolves a RAW token to a row, never the reverse —
     * and keeping it out of serialized output means an accidental
     * `->toArray()` into an Inertia prop cannot leak it to the browser.
     */
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'date_issued'     => 'date',
            'series_year'     => 'integer',
            'sequence_no'     => 'integer',
            'file_size'       => 'integer',
            'qr_generated_at' => 'datetime',
            'activated_at'    => 'datetime',
            'archived_at'     => 'datetime',
            'revoked_at'      => 'datetime',
            'restored_at'     => 'datetime',
            'deleted_at'      => 'datetime',
        ];
    }

    /** @return HasMany<HrdDocumentAuditLog, $this> */
    public function auditEntries(): HasMany
    {
        return $this->hasMany(HrdDocumentAuditLog::class, 'document_id');
    }

    /**
     * The legacy table predates Laravel's SoftDeletes trait and uses a plain
     * `deleted_at` DATETIME with no accompanying Eloquent behaviour. Rather
     * than adopt SoftDeletes (whose global scope would change what the legacy
     * app and this app each consider visible), every query here filters
     * explicitly through this scope.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->whereNull('deleted_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * The status to actually show. Currently the stored column verbatim.
     *
     * Kept as a seam rather than reading `status` directly at each call site:
     * this previously layered a virtual EXPIRED state over an ACTIVE row past
     * its expires_at. That concept was removed at the office's request (the
     * expires_at column survives in the schema, unused, carrying old values),
     * but callers still ask for "the status to show" through one place.
     */
    public function effectiveStatus(): string
    {
        return $this->status;
    }

    /**
     * Whether a token pointing at this row should resolve to real content
     * on the public page at all.
     *
     * DRAFT was never issued to anyone. A token exists for it from creation
     * time, but that must not mean it can be "verified" before HRD activates
     * it.
     */
    public function isPubliclyVerifiable(): bool
    {
        return $this->status !== 'DRAFT';
    }

    /** True when `created_by` names a submitting division rather than an HRD user. */
    public function isExternalSubmission(): bool
    {
        return in_array($this->created_by, self::ALLOWED_SUBMITTER_DIVISIONS, true);
    }

    /** e.g. "Regional Office Order No. 015, s. 2026". */
    public function seriesLabel(): ?string
    {
        if (! $this->sequence_no || ! $this->series_year) {
            return null;
        }

        return sprintf('%s %03d, s. %d', $this->document_type, $this->sequence_no, $this->series_year);
    }

    /**
     * The QR's URL, cache-busted with its own qr_generated_at.
     *
     * A regenerated or re-rendered QR overwrites the file at the exact same
     * path, and this site sits behind both Cloudflare and the host's edge CDN,
     * which cache .svg for 7 days regardless of origin headers. Appending the
     * timestamp makes every content change a genuinely new URL, so no cache
     * can serve stale bytes under it. The bare qr_path column stays
     * unversioned — it doubles as the on-disk write path.
     *
     * The files themselves are still served by the legacy site; this returns
     * an absolute URL into it rather than copying 500+ SVGs.
     */
    public function qrDisplayUrl(): ?string
    {
        if (! $this->qr_path) {
            return null;
        }

        $base = rtrim((string) config('otrs.legacy_base_url'), '/') . '/' . ltrim($this->qr_path, '/');

        return $this->qr_generated_at
            ? $base . '?v=' . urlencode($this->qr_generated_at->format('Y-m-d H:i:s'))
            : $base;
    }
}
