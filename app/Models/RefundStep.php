<?php

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step a refund reached, who moved it there, and what they said.
 *
 * @property int $id
 * @property int $refund_request_id
 * @property RefundStatus $status
 * @property string|null $remark
 * @property string|null $made_by
 * @property Carbon $created_at
 */
class RefundStep extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['status' => RefundStatus::class];
    }
}
