<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Which courses are supervisory, who attended them, and the documents asked for. */
class SupervisoryService
{
    /** @return Collection<int, string> */
    public function courses(): Collection
    {
        return DB::table('supervisory_courses')->orderBy('name')->pluck('name');
    }

    public function covers(?Training $training): bool
    {
        return $training !== null
            && $this->courses()->contains(fn (string $name): bool => $this->key($name) === $this->key($training->name));
    }

    public function mark(string $name, bool $supervisory, StaffUser $actor): void
    {
        $supervisory
            ? DB::table('supervisory_courses')->insertOrIgnore(['name' => $name, 'created_at' => now(), 'updated_at' => now()])
            : DB::table('supervisory_courses')->where('name', $name)->delete();

        AuditLog::record(
            $supervisory ? 'SUPERVISORY_COURSE_MARKED' : 'SUPERVISORY_COURSE_UNMARKED',
            'training_name',
            detail: $name,
        );
    }

    /**
     * Attended: marked present on any day, or marked Completed. Registering is not attending.
     *
     * @return Builder<Participant>
     */
    public function attended(): Builder
    {
        return Participant::query()
            ->whereIn('training', $this->courses())
            ->whereNotIn('status', [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED])
            ->where(function (Builder $query): void {
                $query->where('status_training', Participant::TRAINING_COMPLETED);

                foreach (range(1, 5) as $day) {
                    foreach (AttendanceService::ATTENDED as $status) {
                        $query->orWhere("day{$day}_status", 'like', $status . '%');
                    }
                }
            });
    }

    /** Kept outside the web root, beside the participant's other files. */
    public function attach(Participant $participant, UploadedFile $file): void
    {
        $folder = 'admin/hrd/outputs/'
            . CertificateService::safeSegment((string) $participant->training) . '/'
            . CertificateService::dateFolderFor($participant) . '/'
            . CertificateService::safeSegment($participant->rosterName()) . '/Supervisory Document/';
        $name = $participant->id . '_SUP_' . Str::lower(Str::random(12)) . '.' . strtolower($file->getClientOriginalExtension());

        $stored = $file->move(SecureStorage::writeTargetForOutput($folder), $name);

        try {
            DB::table('supervisory_documents')->insert([
                'participant_id' => $participant->id, 'file_path' => $folder . $name, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            @unlink($stored->getPathname());

            throw $e;
        }
    }

    public function verify(Participant $participant, StaffUser $actor): void
    {
        $verified = DB::table('supervisory_documents')->where('participant_id', $participant->id)->whereNull('verified_at')
            ->update(['verified_by' => $actor->username, 'verified_at' => now(), 'updated_at' => now()]);

        if ($verified > 0) {
            AuditLog::record('SUPERVISORY_DOCUMENT_VERIFIED', 'participant', $participant->id,
                detail: 'Supervisory document verified for ' . $participant->fullName());
        }
    }

    public function documentOf(Participant $participant): ?string
    {
        return DB::table('supervisory_documents')->where('participant_id', $participant->id)->value('file_path');
    }

    /** Two spellings that differ only in case or outer spaces are one course, as the database compares them. */
    private function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
