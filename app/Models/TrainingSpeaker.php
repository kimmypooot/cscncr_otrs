<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A speaker of one training, and the days they speak on.
 *
 * @property int $id
 * @property int $training_id
 * @property int $speaker_id
 * @property string|null $topic
 * @property list<int> $days
 * @property-read Speaker $speaker
 */
class TrainingSpeaker extends Model
{
    protected $fillable = ['training_id', 'speaker_id', 'topic', 'days'];

    protected function casts(): array
    {
        return ['days' => 'array'];
    }

    /** @return BelongsTo<Speaker, $this> */
    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Speaker::class);
    }
}
