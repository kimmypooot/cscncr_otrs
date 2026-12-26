<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Somebody who speaks at trainings. Switched off, never deleted: their ratings point here.
 *
 * @property int $id
 * @property string $name
 * @property string|null $position
 * @property string|null $organization
 * @property bool $active
 * @property string $created_by
 */
class Speaker extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function title(): ?string
    {
        return implode(', ', array_filter([$this->position, $this->organization])) ?: null;
    }
}
