<?php

namespace App\Models;

use App\Mail\ParticipantNotice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The subject and wording of an email staff send to participants.
 *
 * The built-in ones have a row only once HRD has edited them, so deleting the
 * row restores the original.
 *
 * @property int $id
 * @property string|null $code
 * @property string $name
 * @property string $subject
 * @property string $body
 * @property string $updated_by
 */
class EmailTemplate extends Model
{
    /** By its code, or by its id when HRD added it. */
    public static function findByKey(string $key): ?self
    {
        return isset(ParticipantNotice::LABELS[$key])
            ? self::query()->firstWhere('code', $key) ?? self::original($key)
            : self::query()->whereNull('code')->find($key);
    }

    /** @return Collection<int, self> The built-in ones first. */
    public static function available(): Collection
    {
        $saved = self::query()->orderBy('name')->get();

        return collect(array_keys(ParticipantNotice::LABELS))
            ->map(fn (string $code): self => $saved->firstWhere('code', $code) ?? self::original($code))
            ->concat($saved->whereNull('code'))
            ->values();
    }

    private static function original(string $code): self
    {
        return (new self)->forceFill([
            'code'    => $code,
            'name'    => ParticipantNotice::LABELS[$code],
            'subject' => ParticipantNotice::SUBJECTS[$code],
            'body'    => trim((string) file_get_contents(resource_path("email-templates/{$code}.md"))),
        ]);
    }

    public function key(): string
    {
        return $this->code ?? (string) $this->id;
    }

    /** @return list<string> The payment statuses it may go to. */
    public function recipients(Training $training): array
    {
        $statuses = ParticipantNotice::RECIPIENTS[$this->code ?? ''] ?? Participant::PAYMENT_STATUSES;

        if ($training->feeLabel() !== 'Free') {
            return $statuses;
        }

        // Everybody holding a slot is confirmed, and nobody is asked to pay.
        return in_array(Participant::STATUS_PAID, $statuses, true)
            ? array_values(array_unique([...$statuses, ...Participant::HOLDS_SLOT]))
            : array_values(array_diff($statuses, Participant::HOLDS_SLOT));
    }
}
