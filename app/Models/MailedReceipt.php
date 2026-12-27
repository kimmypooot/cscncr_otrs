<?php

namespace App\Models;

use App\Enums\MailedReceiptStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A participant's request to have the official receipt sent by courier.
 *
 * @property int $id
 * @property int $participant_id
 * @property string $address
 * @property string $mobile
 * @property string $courier_fee
 * @property string $proof_file
 * @property MailedReceiptStatus $status
 * @property string|null $courier
 * @property string|null $tracking_number
 * @property-read Participant|null $participant
 * @property-read Collection<int, MailedReceiptStep> $steps
 */
class MailedReceipt extends Model
{
    protected function casts(): array
    {
        return ['courier_fee' => 'decimal:2', 'status' => MailedReceiptStatus::class];
    }

    /** @return BelongsTo<Participant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /** @return HasMany<MailedReceiptStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(MailedReceiptStep::class)->orderBy('id');
    }
}
