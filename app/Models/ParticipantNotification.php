<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One line under the bell of a participant's account. It belongs to a
 * registration, not an email address, so it follows a merged account.
 *
 * @property int $id
 * @property int $participant_id
 * @property string $title
 * @property string $training
 * @property string $text
 * @property string $page
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 */
class ParticipantNotification extends Model
{
    public const UPDATED_AT = null;

    public const TRAININGS = 'trainings';

    public const CERTIFICATES = 'certificates';

    /** What an undone decision had said. */
    public const REGISTRATION = 'Registration update';

    public const RECORD = 'Training record updated';

    private const SHOWN = 20;

    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /**
     * Not being able to tell somebody must not stop what staff are doing.
     *
     * @param  int|array<int, int>  $participants  Ids of registrations.
     */
    public static function tell(int|array $participants, string $title, string $training, string $text, string $page = self::TRAININGS): void
    {
        $row = [
            'title'      => mb_substr($title, 0, 120),
            'training'   => mb_substr($training, 0, 255),
            'text'       => $text,
            'page'       => $page,
            'created_at' => now(),
        ];

        try {
            foreach (array_chunk((array) $participants, 500) as $ids) {
                self::query()->insert(array_map(fn (int $id): array => ['participant_id' => $id, ...$row], $ids));
            }
        } catch (Throwable $e) {
            Log::error('[participant-notification] not saved', ['title' => $title, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfAccount(Builder $query, string $email): Builder
    {
        return $query->whereIn('participant_id', Participant::query()->registeredWith($email)->select('id'));
    }

    /** @return array{unread: int, items: list<array<string, mixed>>} */
    public static function bell(string $email): array
    {
        return [
            'unread' => self::query()->ofAccount($email)->whereNull('read_at')->count(),
            'items'  => array_values(self::query()->ofAccount($email)->latest('id')->limit(self::SHOWN)->get()
                ->map(fn (self $n): array => [
                    'id'       => $n->id,
                    'title'    => $n->title,
                    'training' => $n->training,
                    'text'     => $n->text,
                    'page'     => $n->page,
                    'unread'   => $n->read_at === null,
                    'when'     => $n->created_at->setTimezone('Asia/Manila')->format('F j, Y, g:i A'),
                ])->all()),
        ];
    }
}
