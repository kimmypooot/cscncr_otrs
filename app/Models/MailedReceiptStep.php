<?php

namespace App\Models;

use App\Enums\MailedReceiptStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step a mailed receipt reached, who moved it there, and what they said.
 *
 * @property int $id
 * @property int $mailed_receipt_id
 * @property MailedReceiptStatus $status
 * @property string|null $remark
 * @property string|null $made_by
 * @property Carbon $created_at
 */
class MailedReceiptStep extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['status' => MailedReceiptStatus::class];
    }
}
