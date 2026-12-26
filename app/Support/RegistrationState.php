<?php

namespace App\Support;

use App\Models\Participant;
use Illuminate\Support\Collection;

/** The one thing a registration is waiting for. The pages word it; this decides it. */
class RegistrationState
{
    public static function of(Participant $participant, bool $free, bool $upcoming, bool $canUpload): string
    {
        $settled = $free || $participant->hasPaid();

        return match (true) {
            $participant->status === Participant::STATUS_CANCELLED     => 'cancelled',
            $participant->status === Participant::STATUS_NOT_QUALIFIED => 'not_qualified',
            $settled && $participant->hasCompletedTraining()           => 'completed',
            $settled && $upcoming                                      => 'ready',
            $settled                                                   => 'ended',
            (string) $participant->proof_file !== ''                   => 'checking',
            $canUpload                                                 => 'pay',
            default                                                    => 'contact',
        };
    }

    /** What the page leads with, most pressing first. */
    private const ORDER = ['pay', 'contact', 'ready', 'checking'];

    /**
     * The registration to lead with; the earliest within each kind, one with no
     * date last. Once a training is over only a payment still counts: an old
     * unpaid registration must not say "contact HRD" for ever.
     *
     * @param  Collection<int,array<string,mixed>>  $rows  each with id, state, starts and upcoming
     */
    public static function next(Collection $rows): ?int
    {
        return $rows
            // Nothing to do while the office decides a request to withdraw.
            ->reject(fn (array $row) => $row['withdrawing'] ?? false)
            ->filter(fn (array $row) => $row['state'] === 'pay' || (($row['upcoming'] ?? true) && in_array($row['state'], self::ORDER, true)))
            ->sortBy([
                fn (array $a, array $b) => array_search($a['state'], self::ORDER, true) <=> array_search($b['state'], self::ORDER, true),
                fn (array $a, array $b) => ($a['starts'] ?? '9999') <=> ($b['starts'] ?? '9999'),
            ])
            ->first()['id'] ?? null;
    }
}
