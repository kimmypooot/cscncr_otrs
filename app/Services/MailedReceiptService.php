<?php

namespace App\Services;

use App\Enums\MailedReceiptStatus;
use App\Mail\ParticipantUpdate;
use App\Models\MailedReceipt;
use App\Models\MailedReceiptStep;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Support\CourierSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Sending an official receipt by courier: the participant asks and pays the courier fee, and HRD walks it to delivery. */
class MailedReceiptService
{
    /** Paid with a receipt, no request under way and none already delivered. Whether requests are taken at all is CourierSettings::open(). */
    public function canRequest(Participant $participant): bool
    {
        return $participant->hasPaid()
            && trim((string) $participant->orno) !== ''
            && ! $participant->mailedReceipts->contains(fn (MailedReceipt $receipt): bool => ! in_array($receipt->status, [MailedReceiptStatus::Declined, MailedReceiptStatus::Cancelled], true));
    }

    /** @param  array{address:string, mobile:string}  $data */
    public function request(Participant $participant, array $data, UploadedFile $proof): MailedReceipt
    {
        // Checked before the file is stored, and again under the lock.
        $this->assertCanRequest($participant);

        $folder = 'admin/hrd/outputs/'
            . CertificateService::safeSegment((string) $participant->training) . '/'
            . CertificateService::dateFolderFor($participant) . '/'
            . CertificateService::safeSegment($participant->rosterName()) . '/Courier Fee/';
        $name = $participant->id . '_COURIER_' . now('Asia/Manila')->format('Ymd_His') . '_' . Str::lower(Str::random(6))
            . '.' . strtolower($proof->getClientOriginalExtension());
        $stored = $proof->move(SecureStorage::writeTargetForOutput($folder), $name);

        try {
            $receipt = DB::transaction(function () use ($participant, $data, $folder, $name): MailedReceipt {
                $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);
                $fee = $this->assertCanRequest($locked);

                $receipt = MailedReceipt::forceCreate([
                    'participant_id' => $locked->id,
                    'address'        => $data['address'],
                    'mobile'         => $data['mobile'],
                    'courier_fee'    => $fee,
                    'proof_file'     => $folder . $name,
                    'status'         => MailedReceiptStatus::Checking,
                ]);
                $this->step($receipt, null, null);

                return $receipt;
            });
        } catch (Throwable $e) {
            @unlink($stored->getPathname());

            throw $e;
        }

        AuditLog::record('MAILED_RECEIPT_REQUESTED', 'participant', $participant->id,
            detail: "Mailed receipt no. {$receipt->id} asked by the participant, for " . $participant->fullName(), actor: 'participant');

        return $receipt;
    }

    /** The participant's own way out, until HRD has confirmed the courier fee. */
    public function cancel(MailedReceipt $receipt): void
    {
        DB::transaction(function () use ($receipt): void {
            $locked = MailedReceipt::query()->lockForUpdate()->findOrFail($receipt->id);

            if ($locked->status !== MailedReceiptStatus::Checking) {
                throw ValidationException::withMessages(['status' => 'This request can no longer be cancelled. Please contact HRD.']);
            }

            $locked->forceFill(['status' => MailedReceiptStatus::Cancelled])->save();
            $this->step($locked, null, null);
        });

        AuditLog::record('MAILED_RECEIPT_CANCELLED', 'participant', $receipt->participant_id,
            detail: "Mailed receipt no. {$receipt->id} cancelled by the participant", actor: 'participant');
    }

    /**
     * @param  MailedReceiptStatus  $from  The step the page showed, so an old page cannot move it twice.
     * @param  array{courier:string, tracking_number:string}|null  $shipping  Needed to mark it shipped.
     */
    public function advance(MailedReceipt $receipt, MailedReceiptStatus $from, ?array $shipping, ?string $remark, StaffUser $actor): MailedReceipt
    {
        return $this->move($receipt, $from, $from->next(), $shipping, $remark, $actor);
    }

    public function decline(MailedReceipt $receipt, MailedReceiptStatus $from, string $reason, StaffUser $actor): MailedReceipt
    {
        return $this->move($receipt, $from, MailedReceiptStatus::Declined, null, $reason, $actor);
    }

    /** @param  array{courier:string, tracking_number:string}|null  $shipping */
    private function move(MailedReceipt $receipt, MailedReceiptStatus $from, ?MailedReceiptStatus $to, ?array $shipping, ?string $remark, StaffUser $actor): MailedReceipt
    {
        $moved = DB::transaction(function () use ($receipt, $from, $to, $shipping, $remark, $actor): MailedReceipt {
            $locked = MailedReceipt::query()->lockForUpdate()->findOrFail($receipt->id);

            if ($to === null || $locked->status !== $from || $from->next() === null) {
                throw ValidationException::withMessages(['status' => 'This request has already moved. Please check its new step.']);
            }

            $locked->forceFill(['status' => $to, ...($to === MailedReceiptStatus::Shipped ? (array) $shipping : [])])->save();
            $this->step($locked, $remark, $actor->username);

            return $locked;
        });

        AuditLog::recordChange(
            $moved->status === MailedReceiptStatus::Declined ? 'MAILED_RECEIPT_DECLINED' : 'MAILED_RECEIPT_MOVED',
            'participant',
            $moved->participant_id,
            ['status' => $from->label()],
            ['status' => $moved->status->label(), ...($moved->status === MailedReceiptStatus::Shipped ? $moved->only('courier', 'tracking_number') : [])],
            "Mailed receipt no. {$moved->id}" . ($moved->participant ? ', ' . $moved->participant->fullName() : ''),
        );

        if ($moved->participant !== null) {
            ParticipantUpdate::sendLater($moved->participant, ParticipantUpdate::MAILED_RECEIPT, implode("\n\n", array_filter([
                $moved->status->message(),
                $moved->status === MailedReceiptStatus::Shipped ? "Courier: {$moved->courier}\n\nTracking number: {$moved->tracking_number}" : null,
                $remark,
            ])));
        }

        return $moved;
    }

    /** @return string The courier fee to pay. */
    private function assertCanRequest(Participant $participant): string
    {
        $settings = CourierSettings::open();

        if ($settings === null || ! $this->canRequest($participant)) {
            throw ValidationException::withMessages(['address' => 'You cannot ask for this receipt to be mailed. Please contact HRD.']);
        }

        return $settings['courier_fee'];
    }

    private function step(MailedReceipt $receipt, ?string $remark, ?string $by): void
    {
        MailedReceiptStep::forceCreate(['mailed_receipt_id' => $receipt->id, 'status' => $receipt->status, 'remark' => $remark, 'made_by' => $by]);
    }

    /** @return list<array{label:string, message:string, remark:?string, at:string, by:?string}> */
    public function history(MailedReceipt $receipt): array
    {
        return array_values($receipt->steps->map(fn (MailedReceiptStep $step): array => [
            'label'   => $step->status->label(),
            'message' => $step->status->message(),
            'remark'  => $step->remark,
            'at'      => $step->created_at->timezone('Asia/Manila')->format('F j, Y'),
            'by'      => $step->made_by,
        ])->all());
    }
}
