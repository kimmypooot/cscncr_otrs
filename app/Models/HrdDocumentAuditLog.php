<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit trail for the Document module: every lifecycle event on a
 * document, plus every public verification attempt.
 *
 * Legacy table (`hrd_document_audit_log`), not migrated by Laravel.
 *
 * Append-only is a property this code must preserve, not something the schema
 * enforces: nothing here may ever expose an update or delete path. A
 * verification record that can be edited after the fact answers no question
 * worth asking.
 *
 * @property int $id
 * @property int|null $document_id
 * @property string $action
 * @property string|null $actor
 * @property string|null $detail
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable|null $created_at
 */
class HrdDocumentAuditLog extends Model
{
    protected $table = 'hrd_document_audit_log';

    /**
     * The table has only created_at (MySQL DEFAULT CURRENT_TIMESTAMP) and no
     * updated_at, so Eloquent's two-column timestamp handling is switched off
     * and the database supplies the value.
     */
    public $timestamps = false;

    protected $fillable = [
        'document_id', 'action', 'actor', 'detail', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'created_at'  => 'datetime',
            'document_id' => 'integer',
        ];
    }

    /**
     * document_id is nullable: a VERIFY_NOT_FOUND hit has no document row to
     * attach itself to, which is exactly why those entries are worth keeping.
     *
     * @return BelongsTo<HrdDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(HrdDocument::class, 'document_id');
    }
}
