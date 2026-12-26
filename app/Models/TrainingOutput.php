<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One file a participant handed in for one training day, and what staff decided about it.
 *
 * @property int $id
 * @property int $participant_id
 * @property int $training_id
 * @property int $day
 * @property string $file_path
 * @property string $original_name
 * @property string $status
 * @property string|null $remark
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 */
class TrainingOutput extends Model
{
    /** Nothing handed in. Never stored. */
    public const MISSING = 'missing';

    public const TO_REVIEW = 'review';

    public const APPROVED = 'approved';

    public const RETURNED = 'returned';

    protected function casts(): array
    {
        return ['day' => 'integer', 'reviewed_at' => 'datetime'];
    }
}
