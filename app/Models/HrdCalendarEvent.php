<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An entry on the HRD calendar (`hrd_calendar`, shared with the legacy app).
 * There is no type column: the legacy stores the type AS its colour.
 *
 * @property int $id
 * @property string $title
 * @property CarbonImmutable $start
 * @property CarbonImmutable $end
 * @property string|null $color
 */
class HrdCalendarEvent extends Model
{
    protected $table = 'hrd_calendar';

    public $timestamps = false;

    /** @var array<string, string> label => stored colour */
    public const TYPES = [
        'Training'       => '#4CAF50',
        'Activity/Event' => '#2196F3',
        'Leave'          => '#FF9800',
    ];

    /** @var array<string, array{int, int}> recurrence => [months between, copies]. The legacy's horizons. */
    public const RECURRENCES = [
        'monthly'   => [1, 48],
        'quarterly' => [3, 20],
        'annually'  => [12, 10],
    ];

    protected function casts(): array
    {
        return ['start' => 'datetime', 'end' => 'datetime'];
    }
}
