<?php

namespace App\Models;

use App\Enums\AgencyFileKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One paper of an agency request. A newer one of the same kind does not remove the earlier.
 *
 * @property int $id
 * @property int $agency_request_id
 * @property AgencyFileKind $kind
 * @property string $file_path
 * @property string $original_name
 * @property CarbonImmutable $created_at
 * @property-read AgencyRequest $request
 */
class AgencyRequestFile extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['kind' => AgencyFileKind::class];
    }

    /** @return BelongsTo<AgencyRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(AgencyRequest::class, 'agency_request_id');
    }
}
