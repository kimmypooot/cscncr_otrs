<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One decision on the Duplicate Accounts page: merged, or different people.
 *
 * @property int $id
 * @property string $group_key
 * @property string $person
 * @property string|null $kept_email
 * @property int $registrations
 * @property array<string, mixed>|null $undo
 * @property string $decided_by
 * @property CarbonImmutable|null $undone_at
 * @property CarbonImmutable $created_at
 */
class AccountMerge extends Model
{
    protected $guarded = [];

    protected $hidden = ['undo'];

    protected function casts(): array
    {
        return ['undo' => 'encrypted:array', 'undone_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
