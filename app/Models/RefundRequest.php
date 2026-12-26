<?php

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A participant's request to have a fee returned.
 *
 * @property int $id
 * @property int $participant_id
 * @property string $amount
 * @property string $reason
 * @property string $account_name
 * @property string $bank_name
 * @property string $account_number
 * @property RefundStatus $status
 * @property-read Participant|null $participant
 * @property-read Collection<int, RefundStep> $steps
 */
class RefundRequest extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'account_number' => 'encrypted', 'status' => RefundStatus::class];
    }

    /** @return BelongsTo<Participant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /** @return HasMany<RefundStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(RefundStep::class)->orderBy('id');
    }
}
