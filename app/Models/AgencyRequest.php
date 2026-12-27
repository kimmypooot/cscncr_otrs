<?php

namespace App\Models;

use App\Enums\AgencyFileKind;
use App\Enums\AgencyRequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An agency asking for a training for its own people.
 *
 * @property int $id
 * @property string $email
 * @property string $requester_name
 * @property string $agency
 * @property string $title
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property string $venue
 * @property int|null $people
 * @property AgencyRequestStatus $status
 * @property string|null $handled_by
 * @property string|null $requirements
 * @property CarbonImmutable|null $confirmed_start
 * @property CarbonImmutable|null $confirmed_end
 * @property string|null $confirmed_venue
 * @property string|null $payment_amount
 * @property string|null $reason
 * @property CarbonImmutable|null $ord_told_at
 * @property CarbonImmutable|null $training_added_at
 * @property CarbonImmutable|null $documents_complete_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, AgencyRequestFile> $files
 */
class AgencyRequest extends Model
{
    protected function casts(): array
    {
        return [
            'status'                => AgencyRequestStatus::class,
            'start_date'            => 'date',
            'end_date'              => 'date',
            'confirmed_start'       => 'date',
            'confirmed_end'         => 'date',
            'payment_amount'        => 'decimal:2',
            'ord_told_at'           => 'datetime',
            'training_added_at'     => 'datetime',
            'documents_complete_at' => 'datetime',
        ];
    }

    /** @return HasMany<AgencyRequestFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(AgencyRequestFile::class)->orderBy('id');
    }

    /** @return list<AgencyFileKind> Still needed from the agency after the training. */
    public function missing(): array
    {
        return array_values(array_filter(
            AgencyFileKind::required(),
            fn (AgencyFileKind $kind): bool => ! $this->files->contains('kind', $kind),
        ));
    }

    /**
     * Those whose next move is HRD's.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWaitingForHrd(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereIn('status', [AgencyRequestStatus::Pending, AgencyRequestStatus::Review])
            ->orWhere(fn (Builder $q) => $q
                ->where('status', AgencyRequestStatus::Confirmed)
                ->where(fn (Builder $q) => $q->whereNull('training_added_at')->orWhereNotNull('documents_complete_at'))));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWaitingForAgency(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('status', AgencyRequestStatus::Requirements)
            ->orWhere(fn (Builder $q) => $q
                ->where('status', AgencyRequestStatus::Confirmed)
                ->whereNotNull('training_added_at')
                ->whereNull('documents_complete_at')));
    }
}
