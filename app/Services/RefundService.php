<?php

namespace App\Services;

use App\Enums\RefundStatus;
use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\RefundRequest;
use App\Models\RefundStep;
use App\Models\StaffUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Returning a fee: the participant asks, and HRD walks it to payment one step at a time. */
class RefundService
{
    /** Cancelled after paying, with no request under way and none already paid. */
    public function canRequest(Participant $participant): bool
    {
        return $participant->status === Participant::STATUS_CANCELLED
            && trim((string) $participant->orno) !== ''
            && ! RefundRequest::query()->where('participant_id', $participant->id)->where('status', '!=', RefundStatus::Declined)->exists();
    }

    /** @param  array<string, mixed>  $data  Validated: the amount, the reason and the account. */
    public function request(Participant $participant, array $data): RefundRequest
    {
        $refund = DB::transaction(function () use ($participant, $data): RefundRequest {
            $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);

            if (! $this->canRequest($locked)) {
                throw ValidationException::withMessages(['reason' => 'You cannot ask for a refund of this training. Please contact HRD.']);
            }

            $refund = RefundRequest::forceCreate([...$data, 'participant_id' => $locked->id, 'status' => RefundStatus::Review]);
            $this->step($refund, null, null);

            return $refund;
        });

        // Never the bank account: the activity log is read by more people than the refund is.
        AuditLog::record('REFUND_REQUESTED', 'participant', $participant->id,
            detail: "Refund no. {$refund->id} asked by the participant, for " . $participant->fullName(), actor: 'participant');

        return $refund;
    }

    /** @param  RefundStatus  $from  The step the page showed, so an old page cannot move it twice. */
    public function advance(RefundRequest $refund, RefundStatus $from, ?string $amount, ?string $remark, StaffUser $actor): RefundRequest
    {
        return $this->move($refund, $from, $from->next(), $amount, $remark, $actor);
    }

    public function decline(RefundRequest $refund, RefundStatus $from, string $reason, StaffUser $actor): RefundRequest
    {
        return $this->move($refund, $from, RefundStatus::Declined, null, $reason, $actor);
    }

    private function move(RefundRequest $refund, RefundStatus $from, ?RefundStatus $to, ?string $amount, ?string $remark, StaffUser $actor): RefundRequest
    {
        [$before, $moved] = DB::transaction(function () use ($refund, $from, $to, $amount, $remark, $actor): array {
            $locked = RefundRequest::query()->lockForUpdate()->findOrFail($refund->id);

            if ($to === null || $locked->status !== $from || $from->next() === null) {
                throw ValidationException::withMessages(['status' => 'This refund has already moved. Please check its new step.']);
            }

            if ($to !== RefundStatus::Declined && $locked->participant?->status !== Participant::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['status' => 'This registration is no longer cancelled, so its fee is not refunded. Decline the request instead.']);
            }

            $before = ['status' => $locked->status->label(), 'amount' => $locked->amount];
            $locked->forceFill(['status' => $to, ...($amount !== null && $from === RefundStatus::Review ? ['amount' => $amount] : [])])->save();
            $this->step($locked, $remark, $actor->username);

            return [$before, $locked->refresh()];
        });

        AuditLog::recordChange(
            $moved->status === RefundStatus::Declined ? 'REFUND_DECLINED' : 'REFUND_MOVED',
            'participant',
            $moved->participant_id,
            $before,
            ['status' => $moved->status->label(), 'amount' => $moved->amount],
            "Refund no. {$moved->id}" . ($moved->participant ? ', ' . $moved->participant->fullName() : ''),
        );

        if ($moved->participant !== null) {
            ParticipantUpdate::sendLater($moved->participant, ParticipantUpdate::REFUND, $moved->status->message() . ($remark ? "\n\n" . $remark : ''));
        }

        return $moved;
    }

    private function step(RefundRequest $refund, ?string $remark, ?string $by): void
    {
        RefundStep::forceCreate(['refund_request_id' => $refund->id, 'status' => $refund->status, 'remark' => $remark, 'made_by' => $by]);
    }

    /** @return list<array{label:string, message:string, remark:?string, at:string, by:?string}> */
    public function history(RefundRequest $refund): array
    {
        return array_values($refund->steps->map(fn (RefundStep $step): array => [
            'label'   => $step->status->label(),
            'message' => $step->status->message(),
            'remark'  => $step->remark,
            'at'      => $step->created_at->timezone('Asia/Manila')->format('F j, Y'),
            'by'      => $step->made_by,
        ])->all());
    }
}
