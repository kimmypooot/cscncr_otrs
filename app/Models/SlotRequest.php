<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody waiting for a slot in a full training, or with one held for them.
 * A held slot is already taken off `trainings.slots`. See SlotService.
 *
 * @property int $id
 * @property int $training_id
 * @property string $email
 * @property string $name
 * @property string $status
 * @property CarbonImmutable|null $queued_at
 * @property CarbonImmutable|null $expires_at
 * @property string|null $invited_by The account that reserved it for them.
 * @property string|null $inviter_name
 * @property string|null $inviter_agency
 * @property-read Training|null $training
 */
class SlotRequest extends Model
{
    public const WAITING = 'waiting';

    /** A slot is held until `expires_at`. */
    public const OFFERED = 'offered';

    public const REGISTERED = 'registered';

    /** The held slot was not used in time, or the training began. */
    public const ENDED = 'ended';

    /** They gave it up, or HRD removed them. */
    public const LEFT = 'left';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['queued_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [self::WAITING, self::OFFERED]);
    }

    /** @param  Builder<self>  $query */
    public function scopeQueue(Builder $query, int $trainingId): void
    {
        $query->where('training_id', $trainingId)->where('status', self::WAITING)->orderBy('queued_at')->orderBy('id');
    }

    /** The slot is still theirs. */
    public function isHeld(): bool
    {
        return $this->status === self::OFFERED && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    public function until(): ?string
    {
        return $this->expires_at?->setTimezone('Asia/Manila')->format('F j, Y, g:i A');
    }
}
