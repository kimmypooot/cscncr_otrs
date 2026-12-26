<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link that lets a phone record attendance for one training without a staff login.
 *
 * It can do no more than the account that made it.
 *
 * @property int $id
 * @property int $training_id
 * @property string $token
 * @property string $code_hash
 * @property string|null $label
 * @property bool $practice
 * @property int $created_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $turned_off_at
 * @property CarbonImmutable|null $last_used_at
 * @property-read Training|null $training
 * @property-read StaffUser|null $creator
 */
class AttendanceScanner extends Model
{
    public const ACTIVE = 'active';

    public const OFF = 'off';

    public const EXPIRED = 'expired';

    protected $hidden = ['token', 'code_hash'];

    protected function casts(): array
    {
        return [
            'practice'      => 'boolean',
            'expires_at'    => 'immutable_datetime',
            'turned_off_at' => 'immutable_datetime',
            'last_used_at'  => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    /** @return BelongsTo<StaffUser, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'created_by');
    }

    public function state(): string
    {
        return match (true) {
            // Without its training or the account behind it there is nothing it may do.
            $this->turned_off_at !== null, $this->training === null, $this->creator === null => self::OFF,
            $this->expires_at->isPast() => self::EXPIRED,
            default => self::ACTIVE,
        };
    }
}
