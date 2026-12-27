<?php

namespace App\Services;

use App\Mail\OutputReturned;
use App\Models\EmailLog;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\StaffUser;
use App\Models\Training;
use App\Models\TrainingOutput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What participants hand in for each training day, and the office's answer.
 *
 * participants.dayN_file says which file is current. A decision counts only for
 * that exact file in that training, so a replacement, a file put there by the
 * old OTRS and a transfer all read "to review". dayN_status is attendance, and
 * nothing here touches it.
 */
class TrainingOutputService
{
    public function __construct(private readonly ParticipantService $participants) {}

    public function setCollecting(Training $training, bool $on, StaffUser $actor): void
    {
        abort_unless($actor->isHrdAdmin(), 403);

        $table = DB::table('output_trainings');
        $changed = $on
            ? $table->insertOrIgnore(['training_id' => $training->id, 'created_by' => $actor->username, 'created_at' => now()])
            : $table->where('training_id', $training->id)->delete();

        if ($changed > 0) {
            AuditLog::record($on ? 'OUTPUTS_COLLECTING_ON' : 'OUTPUTS_COLLECTING_OFF', 'training', $training->id, detail: $training->name);
        }
    }

    /**
     * Whose outputs are collected: paid, on a promissory note, or on a training with no fee.
     *
     * @return Builder<Participant>
     */
    public function expected(Training $training): Builder
    {
        return Participant::query()->forTraining($training)->whereIn('status', $this->statuses($training));
    }

    /** @return list<string> */
    private function statuses(Training $training): array
    {
        return [
            Participant::STATUS_PAID,
            Participant::STATUS_PROMISSORY_NOTE,
            ...($training->feeLabel() === 'Free' ? [Participant::STATUS_PENDING] : []),
        ];
    }

    public function applies(Participant $participant, ?Training $training): bool
    {
        return $training !== null
            && in_array($participant->status, $this->statuses($training), true)
            && $training->collectsOutputs();
    }

    /** @return list<array{day:int, date:string, open:bool, state:string, remark:?string, name:?string, file:?string}> */
    public function days(Participant $participant, Training $training): array
    {
        $today = now('Asia/Manila')->toDateString();
        $days = [];

        foreach (AttendanceService::dates($training) as $i => $date) {
            $path = trim((string) $participant->{'day' . ($i + 1) . '_file'});
            $row = $path === '' ? null : $this->current($participant, $training, $i + 1, $path);

            $days[] = [
                'day'    => $i + 1,
                'date'   => $date->format('F j'),
                'open'   => $date->toDateString() <= $today,
                'state'  => $path === '' ? TrainingOutput::MISSING : ($row->status ?? TrainingOutput::TO_REVIEW),
                'remark' => $row?->remark,
                'name'   => $path === '' ? null : ($row->original_name ?? basename($path)),
                // Says which file was looked at, without giving out its path.
                'file'   => $path === '' ? null : self::fingerprint($path),
            ];
        }

        return $days;
    }

    /** The record of the file now in the slot, if it was handed in for this training. */
    private function current(Participant $participant, Training $training, int $day, string $path): ?TrainingOutput
    {
        return $participant->outputs->last(fn (TrainingOutput $o): bool => $o->day === $day
            && $o->training_id === $training->id
            && $o->file_path === $path);
    }

    private static function fingerprint(string $path): string
    {
        return hash('sha256', $path);
    }

    /** The file it replaces, if any, stays on disk and in the table. */
    public function submit(Participant $participant, int $day, UploadedFile $file): void
    {
        $training = $this->participants->trainingOf($participant);

        if ($training === null) {
            throw ValidationException::withMessages(['file' => 'Outputs are not being collected for this training.']);
        }

        $folder = 'admin/hrd/outputs/'
            . CertificateService::safeSegment((string) $participant->training) . '/'
            . CertificateService::dateFolderFor($participant) . '/'
            . CertificateService::safeSegment($participant->rosterName()) . '/Day ' . $day . '/';
        $name = $participant->id . '_DAY' . $day . '_' . now('Asia/Manila')->format('Ymd_His') . '_' . Str::lower(Str::random(6))
            . '.' . strtolower($file->getClientOriginalExtension());
        $column = 'day' . $day . '_file';

        // Checked before the file is stored, and again under the lock.
        $this->assertCanSubmit($participant, $training, $day);
        $original = mb_substr($file->getClientOriginalName(), 0, 254);
        $stored = $file->move(SecureStorage::writeTargetForOutput($folder), $name);

        try {
            $previous = DB::transaction(function () use ($participant, $training, $day, $column, $folder, $name, $original): string {
                $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);
                $this->assertCanSubmit($locked, $training, $day);
                $previous = (string) $locked->{$column};

                TrainingOutput::forceCreate([
                    'participant_id' => $locked->id,
                    'training_id'    => $training->id,
                    'day'            => $day,
                    'file_path'      => $folder . $name,
                    'original_name'  => $original,
                    'status'         => TrainingOutput::TO_REVIEW,
                ]);
                $locked->forceFill([$column => $folder . $name])->save();

                return $previous;
            });
        } catch (Throwable $e) {
            @unlink($stored->getPathname());

            throw $e;
        }

        AuditLog::record(
            'OUTPUT_UPLOADED',
            'participant',
            $participant->id,
            before: [$column => $previous],
            after: [$column => $folder . $name],
            detail: "Day {$day} output " . ($previous === '' ? 'uploaded' : 'replaced') . ' by the participant, for ' . $participant->fullName(),
            actor: 'participant',
        );
    }

    private function assertCanSubmit(Participant $participant, Training $training, int $day): void
    {
        $slot = $this->applies($participant, $training) ? ($this->days($participant, $training)[$day - 1] ?? null) : null;

        $problem = match (true) {
            $slot === null                                => 'Outputs are not being collected for this training.',
            ! $slot['open']                               => 'You can upload this from ' . $slot['date'] . '.',
            $slot['state'] === TrainingOutput::APPROVED   => 'This output is already approved, so it can no longer be replaced.',
            default                                       => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['file' => $problem]);
        }
    }

    /** @param  string  $file  The fingerprint of the file staff looked at. */
    public function decide(Participant $participant, int $day, string $file, bool $approve, ?string $remark, StaffUser $actor): void
    {
        $this->participants->assertCanManage($actor, $participant);

        $training = $this->participants->trainingOf($participant);
        $status = $approve ? TrainingOutput::APPROVED : TrainingOutput::RETURNED;
        $remark = $approve ? null : $remark;

        $before = DB::transaction(function () use ($participant, $training, $day, $file, $status, $remark, $actor): ?string {
            $locked = Participant::query()->lockForUpdate()->findOrFail($participant->id);
            $path = trim((string) $locked->{'day' . $day . '_file'});

            if ($training === null || ! $this->applies($locked, $training) || $path === '') {
                throw ValidationException::withMessages(['output' => 'There is no output to review here any more.']);
            }

            if (! hash_equals(self::fingerprint($path), $file)) {
                throw ValidationException::withMessages(['output' => 'The participant has sent a new file since you opened this. Close this box and look at the new one.']);
            }

            $row = $this->current($locked, $training, $day, $path)
                // Put there by the old OTRS, or handed in before a transfer.
                ?? (new TrainingOutput)->forceFill([
                    'participant_id' => $locked->id,
                    'training_id'    => $training->id,
                    'day'            => $day,
                    'file_path'      => $path,
                    'original_name'  => mb_substr(basename($path), 0, 254),
                    'status'         => TrainingOutput::TO_REVIEW,
                ]);

            // A second click must not send a second email.
            if ($row->status === $status && $row->remark === $remark) {
                return null;
            }

            $before = $row->status;
            $row->forceFill(['status' => $status, 'remark' => $remark, 'reviewed_by' => $actor->username, 'reviewed_at' => now()])->save();

            return $before;
        });

        if ($before === null) {
            return;
        }

        AuditLog::record(
            $approve ? 'OUTPUT_APPROVED' : 'OUTPUT_RETURNED',
            'participant',
            $participant->id,
            before: ['status' => $before],
            after: ['status' => $status, 'remark' => $remark],
            detail: "Day {$day} output, for " . $participant->fullName(),
        );

        ParticipantNotification::tell(
            $participant->id,
            "Day {$day} output " . ($approve ? 'approved' : 'returned'),
            (string) $participant->training,
            $approve ? 'The office approved what you sent.' : "Please correct it and send it again.\nReason: {$remark}",
        );

        if (! $approve && trim((string) $participant->email) !== '') {
            // After the response, so a slow mail server does not hold up staff.
            defer(function () use ($participant, $day, $remark): void {
                try {
                    EmailLog::send($participant->email, new OutputReturned($participant, $day, (string) $remark), $participant);
                } catch (Throwable $e) {
                    Log::error('[training-output] email not sent', ['participant_id' => $participant->id, 'error' => $e->getMessage()]);
                }
            });
        }
    }

    /**
     * People who completed the training with an output missing or not approved.
     *
     * @return list<array{name:string, days:string}>
     */
    public function unfinished(Training $training, StaffUser $actor): array
    {
        if (! $training->collectsOutputs()) {
            return [];
        }

        $people = $this->expected($training)
            ->visibleTo($actor)
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->with('outputs')
            ->inRosterOrder()
            ->get();
        $unfinished = [];

        foreach ($people as $participant) {
            $days = array_column(
                array_filter($this->days($participant, $training), fn (array $d): bool => $d['state'] !== TrainingOutput::APPROVED),
                'day',
            );

            if ($days !== []) {
                $unfinished[] = ['name' => $participant->rosterName(), 'days' => 'Day ' . implode(', ', $days)];
            }
        }

        return $unfinished;
    }
}
