<?php

namespace App\Models;

use App\Services\AttendanceService;
use Illuminate\Database\Eloquent\Model;

/**
 * What HRD adds to the public page of a special event.
 *
 * @property int $id
 * @property int $training_id
 * @property string|null $poster The address it is shown at.
 * @property string|null $poster_alt
 * @property list<array{day:int, time:string, title:string}> $programme
 * @property bool $show_experts
 * @property string $updated_by
 */
class EventPage extends Model
{
    protected $fillable = ['training_id', 'poster', 'poster_alt', 'programme', 'show_experts', 'updated_by'];

    protected function casts(): array
    {
        return ['programme' => 'array', 'show_experts' => 'boolean'];
    }

    public static function of(Training $training): ?self
    {
        return self::query()->where('training_id', $training->id)->first();
    }

    /** @return list<array{day:int, label:string, items:list<array{time:string, title:string}>}> Days with nothing on them are left out. */
    public function days(Training $training): array
    {
        $days = [];

        foreach (AttendanceService::dates($training) as $i => $date) {
            $items = array_values(array_filter($this->programme, fn (array $row): bool => $row['day'] === $i + 1));

            if ($items !== []) {
                $days[] = [
                    'day'   => $i + 1,
                    'label' => $date->format('l, F j, Y'),
                    'items' => array_map(fn (array $row): array => ['time' => $row['time'], 'title' => $row['title']], $items),
                ];
            }
        }

        return $days;
    }
}
