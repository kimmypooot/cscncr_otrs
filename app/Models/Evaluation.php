<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One participant's answers for one training day.
 *
 * @property int $id
 * @property int $participant_id
 * @property int $training_id
 * @property int $day
 * @property string|null $learned
 * @property string|null $liked_most
 * @property string|null $needs_improvement
 * @property string|null $suggestions
 * @property-read Collection<int, SpeakerRating> $ratings
 */
class Evaluation extends Model
{
    protected $fillable = ['participant_id', 'training_id', 'day', 'learned', 'liked_most', 'needs_improvement', 'suggestions'];

    protected function casts(): array
    {
        return ['day' => 'integer'];
    }

    /** @return HasMany<SpeakerRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(SpeakerRating::class);
    }
}
