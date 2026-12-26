<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One participant's rating of one speaker, 1 (Strongly Disagree) to 5 (Strongly Agree).
 *
 * @property int $id
 * @property int $evaluation_id
 * @property int $speaker_id
 * @property int $knowledge
 * @property int $interaction
 * @property int $engagement
 * @property int $pace
 * @property string|null $comments
 */
class SpeakerRating extends Model
{
    public $timestamps = false;

    protected $fillable = ['evaluation_id', 'speaker_id', 'knowledge', 'interaction', 'engagement', 'pace', 'comments'];
}
