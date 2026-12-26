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

    /**
     * The registration to pay for first. One with no date comes last.
     *
     * @param  Collection<int,array<string,mixed>>  $rows  each with id, state and starts
     */
    public static function next(Collection $rows): ?int
    {
        return $rows->where('state', 'pay')->sortBy(fn (array $row) => $row['starts'] ?? '9999')->first()['id'] ?? null;
    }
}
