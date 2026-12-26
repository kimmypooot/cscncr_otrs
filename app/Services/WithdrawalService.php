<?php

namespace App\Services;

use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asking to withdraw, and the office's answer.
 *
 * The slot is held until somebody approves. Like ParticipantService, everything
 * here locks the participant first, so two staff cannot decide the same request.
 */
class WithdrawalService
{
    public function __construct(private readonly ParticipantService $participants) {}

    /** Holds a slot, and the training has not begun. */
    public function canRequest(Participant $participant): bool
    {
        $starts = $participant->training_start_date?->toDateString();

        return in_array($participant->status, Participant::HOLDS_SLOT, true)
            && ($starts === null || $starts > now('Asia/Manila')->toDateString())
            && ! $participant->withdrawals()->pending()->exists();
    }

    public function request(Participant $participant, string $reason): void
    {
        DB::transaction(function () use ($participant, $reason): void {
            $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);

            if (! $this->canRequest($locked)) {
                throw ValidationException::withMessages(['reason' => 'You cannot ask to withdraw from this training any more. Please contact HRD.']);
            }

            WithdrawalRequest::forceCreate(['participant_id' => $locked->id, 'reason' => $reason]);
        });

        // Without the reason: it can be a private matter, and it is kept with the request.
        AuditLog::record('WITHDRAWAL_REQUESTED', 'participant', $participant->id,
            detail: 'Asked by the participant, for ' . $participant->fullName(), actor: 'participant');
    }

    public function decide(Participant $participant, bool $approve, ?string $remark, StaffUser $actor): void
    {
        $this->participants->assertCanManage($actor, $participant);

        $before = DB::transaction(function () use ($participant, $approve, $remark, $actor): string {
            $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);
            $request = $locked->withdrawals()->pending()->lockForUpdate()->first();

            if ($request === null) {
                throw ValidationException::withMessages(['withdrawal' => 'This request has already been decided.']);
            }

            $request->forceFill([
                'status'     => $approve ? WithdrawalRequest::APPROVED : WithdrawalRequest::DECLINED,
                'remark'     => $remark,
                'decided_by' => $actor->username,
                'decided_at' => now(),
            ]);

            $before = $locked->status;

            if ($approve) {
                // Not twice, should the old OTRS have made an earlier withdrawal active again.
                $request->slot_returned = WithdrawalRequest::slotReturned($locked->id)
                    || Training::query()->whereKey($this->participants->trainingOf($locked)?->id)->whereNotNull('slots')->increment('slots') > 0;
                $locked->forceFill(['status' => Participant::STATUS_CANCELLED])->save();
            }

            $request->save();

            return $before;
        });

        AuditLog::record(
            $approve ? 'WITHDRAWAL_APPROVED' : 'WITHDRAWAL_DECLINED',
            'participant',
            $participant->id,
            before: $approve ? ['status' => $before] : null,
            after: $approve ? ['status' => Participant::STATUS_CANCELLED] : null,
            detail: 'Request to withdraw ' . ($approve ? 'approved' : 'declined') . ' for ' . $participant->fullName(),
        );

        ParticipantUpdate::sendLater($participant, $approve ? ParticipantUpdate::WITHDRAWN : ParticipantUpdate::NOT_WITHDRAWN, $remark);
    }
}
