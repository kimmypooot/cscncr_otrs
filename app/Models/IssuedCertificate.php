<?php

namespace App\Models;

use App\Enums\CertificateType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One certificate and everything printed on it.
 *
 * The details are kept here rather than read from the participant, so it still
 * verifies after that registration is moved or deleted. One issued to a pasted
 * list has a batch and no participant.
 *
 * @property int $id
 * @property CertificateType $type
 * @property int|null $participant_id
 * @property int|null $certificate_batch_id
 * @property string $recipient_name
 * @property string|null $recipient_position
 * @property string|null $recipient_agency
 * @property string|null $number
 * @property string $token
 * @property string $training_name
 * @property string $date_text
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property string $mode
 * @property string $venue
 * @property int|null $hours
 * @property string|null $hour_type
 * @property string|null $file_path
 * @property string|null $earlier_file
 * @property string $issued_by
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable|null $regenerated_at
 * @property CarbonImmutable|null $emailed_at
 * @property-read Participant|null $participant
 * @property-read CertificateBatch|null $batch
 */
class IssuedCertificate extends Model
{
    protected $guarded = [];

    /** The token opens the public page, so it is never sent to a screen. */
    protected $hidden = ['token', 'file_path', 'earlier_file'];

    protected function casts(): array
    {
        return [
            'type'           => CertificateType::class,
            'starts_on'      => 'immutable_date',
            'ends_on'        => 'immutable_date',
            'issued_at'      => 'immutable_datetime',
            'regenerated_at' => 'immutable_datetime',
            'emailed_at'     => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Participant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /** @return BelongsTo<CertificateBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(CertificateBatch::class, 'certificate_batch_id');
    }

    /** Printed on paper, so it is the permanent address, as DocumentService::verifyUrl() is. */
    public function verifyUrl(): string
    {
        return rtrim((string) config('otrs.legacy_base_url'), '/') . '/verify/' . $this->token;
    }

    /** @return array{id: int, label: string, number: string|null} */
    public function summary(): array
    {
        return ['id' => $this->id, 'label' => $this->type->label(), 'number' => $this->number];
    }

    /** Plain letters, for any computer. The number, or else the id, keeps two people of one name apart. */
    public function fileName(): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9 .,-]+/', '', Str::ascii(($this->number ?? 'Appearance-' . $this->id) . ' ' . $this->recipient_name))) . '.pdf';
    }
}
