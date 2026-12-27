<?php

namespace App\Services;

use App\Mail\ParticipantUpdate;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\StaffUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Takes back a payment or completion decision just made.
 *
 * What to restore stays in the staff member's own session. The browser holds only
 * a key to it, so it cannot choose the records or the values.
 */
class UndoService
{
    /** The button shows for 30 seconds; the rest is time for the click to arrive. */
    private const SECONDS = 35;

    private const SESSION_KEY = 'undo_decisions';

    private const TOO_LATE = 'That can no longer be undone.';

    public function __construct(private readonly ParticipantService $participants) {}

    /**
     * @param  array<int, array<string, string|null>>  $before  Per participant id, the columns the decision changed.
     * @param  array<string, string>  $after  What they were changed to.
     * @return string|null Null when nothing changed, so there is nothing to offer.
     */
    public function offer(StaffUser $actor, string $label, array $before, array $after): ?string
    {
        $before = array_filter($before, fn (array $old): bool => ! $this->same($old, $after));

        if ($before === []) {
            return null;
        }

        $token = (string) Str::uuid();
        $open = array_filter(session(self::SESSION_KEY, []), fn (array $d): bool => $d['at'] >= now()->getTimestamp() - self::SECONDS);

        session([self::SESSION_KEY => [...$open, $token => [
            'actor'  => $actor->id,
            'label'  => $label,
            'at'     => now()->getTimestamp(),
            'before' => $before,
            'after'  => $after,
        ]]]);

        return $token;
    }

    /** @return int How many were restored: all of them, or none and an error. */
    public function apply(string $token, StaffUser $actor): int
    {
        $open = session(self::SESSION_KEY, []);
        $decision = $open[$token] ?? null;

        // Used once, whatever happens next.
        unset($open[$token]);
        session([self::SESSION_KEY => $open]);

        if ($decision === null || $decision['actor'] !== $actor->id || $decision['at'] < now()->getTimestamp() - self::SECONDS) {
            $this->refuse(self::TOO_LATE);
        }

        $ids = array_keys($decision['before']);

        DB::transaction(function () use ($decision, $ids, $actor): void {
            $rows = Participant::query()->visibleTo($actor)->whereKey($ids)->lockForUpdate()->get()->keyBy('id');

            $untouched = $rows->count() === count($ids)
                && $rows->every(fn (Participant $p): bool => $this->same($p->only(array_keys($decision['after'])), $decision['after']));

            if (! $untouched) {
                $this->refuse(self::TOO_LATE . ' The record has been changed since.');
            }

            if (IssuedCertificate::query()->whereIn('participant_id', $ids)
                ->where('issued_at', '>=', now()->setTimestamp($decision['at']))->exists()) {
                $this->refuse(self::TOO_LATE . ' A certificate has been issued since.');
            }

            foreach ($decision['before'] as $id => $old) {
                // Through the payment code, so whatever a payment change sets off happens here too.
                array_key_exists('status', $old)
                    ? $this->participants->recordPayment($rows[$id], (string) $old['status'], $old['orno'], $old['ordate'], $old['collecting_officer'], $actor, notify: false)
                    : $rows[$id]->forceFill($old)->save();
            }
        });

        // It is no longer true.
        ParticipantNotification::query()
            ->whereIn('participant_id', $ids)
            ->whereIn('title', [ParticipantUpdate::PAID, ParticipantNotification::REGISTRATION, ParticipantNotification::RECORD])
            ->where('created_at', '>=', now()->setTimestamp($decision['at']))
            ->delete();

        // Who went back to what: "Pending" => [12, 15].
        $was = [];

        foreach ($decision['before'] as $id => $old) {
            $was[implode(' / ', array_filter($old))][] = $id;
        }

        AuditLog::record(
            'DECISION_UNDONE',
            'participant',
            count($ids) === 1 ? $ids[0] : null,
            before: $decision['after'],
            after: $was,
            detail: 'Undid: ' . $decision['label'],
        );

        return count($ids);
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    private function same(array $one, array $other): bool
    {
        ksort($one);
        ksort($other);

        // Strictly: "0123" and "123" are different OR numbers.
        return array_map(strval(...), $one) === array_map(strval(...), $other);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['undo' => $why]);
    }
}
