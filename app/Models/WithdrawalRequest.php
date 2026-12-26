<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A participant's request to withdraw from a training.
 *
 * @property int $id
 * @property int $participant_id
 * @property string $reason
 * @property string $status
 * @property string|null $remark
 * @property bool $slot_returned
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
class WithdrawalRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['slot_returned' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @param  Builder<WithdrawalRequest>  $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    /** Has this registration already given its slot back? */
    public static function slotReturned(int $participantId): bool
    {
        return self::query()->where('participant_id', $participantId)->where('slot_returned', true)->exists();
    }
}
