<?php

namespace App\Models;

use App\Enums\CertificateType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Certificates issued to a pasted list of names.
 *
 * @property int $id
 * @property CertificateType $type
 * @property string $training_name
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string $mode
 * @property string $venue
 * @property int|null $hours
 * @property string|null $hour_type
 * @property string $issued_by
 * @property CarbonImmutable|null $created_at
 * @property-read int|null $certificates_count
 */
class CertificateBatch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type'       => CertificateType::class,
            'starts_on'  => 'immutable_date',
            'ends_on'    => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<IssuedCertificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(IssuedCertificate::class);
    }
}
