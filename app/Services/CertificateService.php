<?php

namespace App\Services;

use App\Enums\CertificateType;
use App\Mail\CertificateIssued;
use App\Models\CertificateBatch;
use App\Models\EmailLog;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\StaffUser;
use App\Models\Training;
use App\Support\CertificatePdf;
use App\Support\CertificateSignatory;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Issuing training certificates.
 *
 * Only HRD issues, because its officials sign. A field office views and
 * downloads those of its own participants. Both are checked here on every
 * record, since a scoped list does not stop somebody posting another id.
 *
 * Each certificate is drawn once and its file stored. regenerate() is the only
 * way it changes, and its number and QR code stay the same.
 *
 * `participants.cert_file` still names the newest certificate that proves
 * completion, for the code that reads it. A file it named before is never
 * deleted; its path is in the audit log.
 */
class CertificateService
{
    /**
     * The levels printed in "(Credit of ... Training Hours)".
     *
     * @var list<string>
     */
    public const HOUR_TYPES = Training::LEVELS;

    public const MAX_PER_BATCH = 500;

    /** Where the formats are kept. A `cert_file` anywhere else was issued before they existed. */
    private const FOLDER = 'admin/hrd/certificates/issued/';

    /** Consecutive failures that mean the mailbox is refusing, not one bad address. */
    private const GIVE_UP_AFTER = 3;

    public function __construct(private readonly ParticipantService $participants) {}

    // ------------------------------------------------------------- who and when

    /** Why this format cannot be issued for a training held this way, or null. */
    public function notReady(CertificateType $type, string $mode): ?string
    {
        $office = match (true) {
            ! is_file((string) config('otrs.certificates.background'))        => 'The certificate artwork is not on the server yet, so nothing can be issued.',
            blank(config('otrs.certificates.office_address'))                 => 'The office address for certificates is not set yet, so nothing can be issued.',
            default                                                           => null,
        };

        if ($office !== null) {
            return $office;
        }

        foreach ($type->signers() as $signer) {
            $signatory = CertificateSignatory::current($signer);

            if ($signatory['name'] === null) {
                return 'Save the name of the ' . $signer->label() . ' under Certificate Signatories first.';
            }

            if ($mode === 'Online' && $signatory['signature'] === null) {
                return 'For online trainings, this format carries the signature of the ' . $signer->label() . '. Save it under Certificate Signatories first.';
            }
        }

        return null;
    }

    /** A promissory note is not payment. An Appearance, or a training with no fee, has nothing to wait for. */
    public function heldForPayment(Participant $participant, ?Training $training, CertificateType $type): bool
    {
        return $type->provesCompletion() && ! $participant->hasPaid() && ! $this->isFree($training);
    }

    /**
     * People who finished their training and have no certificate of this type yet.
     *
     * @return Builder<Participant>
     */
    public function awaiting(CertificateType $type): Builder
    {
        return Participant::query()
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->whereNotIn('status', [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED])
            ->whereDoesntHave('certificates', fn (Builder $query) => $query->where('type', $type))
            ->when($type === CertificateType::Completion, fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->whereNull('cert_file')->orWhere('cert_file', '')->orWhere('cert_file', 'like', self::FOLDER . '%'))
                ->whereDoesntHave('certificates', fn (Builder $q) => $q->whereNotNull('earlier_file')));
    }

    public function isFree(?Training $training): bool
    {
        return $training?->feeLabel() === 'Free';
    }

    private function assertIssuer(StaffUser $actor): void
    {
        abort_unless($actor->isHrdAdmin(), 403);
    }

    /** @throws ValidationException */
    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** What must be true of the training, whoever is on it. */
    private function assertTrainingReady(CertificateType $type, string $mode, string $field = 'type'): void
    {
        if (! $type->allowedFor($mode)) {
            $this->refuse($field, $type->label() . ' is for face to face trainings only.');
        }

        if (($reason = $this->notReady($type, $mode)) !== null) {
            $this->refuse($field, $reason);
        }
    }

    /** What must be true of the participant now, to issue and to draw again alike. */
    private function eligibleTraining(Participant $participant, CertificateType $type, string $field = 'participant', string $typeField = 'type'): Training
    {
        $name = $participant->fullName();

        if (! $participant->hasCompletedTraining()) {
            $this->refuse($field, $name . ' is not recorded as having completed this training.');
        }

        if (in_array($participant->status, [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED], true)) {
            $this->refuse($field, $name . '\'s registration is marked ' . $participant->status . '.');
        }

        $training = $this->participants->trainingOf($participant)
            ?? $this->refuse($field, $name . '\'s training could not be matched. Check their training dates.');

        $this->assertTrainingReady($type, (string) $training->mode, $typeField);

        if ($this->heldForPayment($participant, $training, $type)) {
            $this->refuse($field, $name . ' is marked ' . ($participant->status ?: 'unpaid') . '. The certificate is held until they are marked Paid.');
        }

        return $training;
    }

    // ------------------------------------------------------------------ issuing

    /** Issue one certificate. Someone who already holds this format keeps the one they have. */
    public function issueFor(
        Participant $participant,
        CertificateType $type,
        string $venue,
        ?int $hours,
        ?string $hourType,
        StaffUser $actor,
    ): IssuedCertificate {
        $this->assertIssuer($actor);

        $training = $this->eligibleTraining($participant, $type);
        $before = ['cert_file' => $participant->cert_file];

        $certificate = $this->numbered(function () use ($participant, $training, $type, $venue, $hours, $hourType, $actor): IssuedCertificate {
            $existing = $participant->certificates()->where('type', $type)->first();

            if ($existing !== null) {
                return $existing;
            }

            $certificate = $this->create([
                'type'           => $type,
                'participant_id' => $participant->id,
                'mode'           => $training->mode,
                'venue'          => $venue,
                'hours'          => $hours,
                'hour_type'      => $hours === null ? null : $hourType,
                'earlier_file'   => $type->provesCompletion() && $this->isEarlier($participant->cert_file) ? $participant->cert_file : null,
                ...$this->details($participant, $training),
            ], $actor);

            if ($type->provesCompletion()) {
                $participant->forceFill(['cert_file' => $certificate->file_path])->save();
            }

            return $certificate;
        });

        // After the save: the audit log has its own connection, so it would outlive a certificate that was undone.
        if ($certificate->wasRecentlyCreated) {
            AuditLog::record(
                'CERTIFICATE_GENERATED',
                'participant',
                $participant->id,
                before: $before,
                after: ['certificate' => $certificate->id, 'type' => $type->value, 'cert_file' => $participant->cert_file, 'hours' => $hours, 'hour_type' => $hourType],
                detail: trim($type->label() . ' ' . $certificate->number) . ' — ' . $participant->fullName() . ' — ' . $certificate->training_name,
            );
            ParticipantNotification::tell(
                $participant->id,
                'Certificate ready',
                (string) $certificate->training_name,
                'You can now download your ' . $type->label() . '.',
                ParticipantNotification::CERTIFICATES,
            );
        }

        return $certificate;
    }

    /**
     * Issue one format to everyone on a training who may have it and does not.
     *
     * For a Completion, someone whose certificate was issued before the formats
     * existed counts as having one.
     *
     * @return array{issued:int,skipped:int,held:int,remaining:int}
     */
    public function issueForTraining(
        Training $training,
        CertificateType $type,
        string $venue,
        ?int $hours,
        ?string $hourType,
        StaffUser $actor,
        int $limit = self::MAX_PER_BATCH,
    ): array {
        $this->assertIssuer($actor);
        $this->assertTrainingReady($type, (string) $training->mode);

        $waiting = $this->awaiting($type)->forTraining($training);

        $needsPayment = $type->provesCompletion() && ! $this->isFree($training);
        $eligible = (clone $waiting)->when($needsPayment, fn (Builder $query) => $query->whereIn('status', Participant::SETTLED_STATUSES));
        $total = (clone $eligible)->count();
        $held = $waiting->count() - $total;

        // A closed tab must not stop half way with nothing recorded.
        ignore_user_abort(true);
        set_time_limit(300);

        $issued = $skipped = 0;

        foreach ($eligible->inRosterOrder()->limit($limit)->get() as $participant) {
            try {
                $this->issueFor($participant, $type, $venue, $hours, $hourType, $actor);
                $issued++;
            } catch (ValidationException) {
                // One stale or unmatched registration should not cost the others theirs.
                $skipped++;
            }
        }

        $result = ['issued' => $issued, 'skipped' => $skipped, 'held' => $held, 'remaining' => $total - $issued - $skipped];

        if ($issued + $skipped > 0) {
            AuditLog::record(
                'CERTIFICATES_ISSUED',
                'training',
                $training->id,
                after: [...$result, 'type' => $type->value, 'hours' => $hours, 'hour_type' => $hourType],
                detail: $issued . ' × ' . $type->label() . ' issued for ' . $training->name,
            );
        }

        return $result;
    }

    /**
     * Redraw a certificate from the registration as it is now. The number and QR
     * code stay, so printed copies still verify.
     *
     * @param  array<string, mixed>  $corrections  columns of the certificate to change
     */
    public function regenerate(IssuedCertificate $certificate, StaffUser $actor, array $corrections = []): void
    {
        $training = $this->assertCanRegenerate($certificate, $actor, $corrections['mode'] ?? null);

        $participant = $certificate->participant;
        $before = $certificate->only(['recipient_name', 'recipient_position', 'recipient_agency', 'training_name', 'date_text', 'mode', 'venue', 'hours', 'hour_type']);

        $certificate->forceFill([
            ...($participant === null || $training === null ? [] : [...$this->details($participant, $training), 'mode' => $training->mode]),
            ...$corrections,
            'regenerated_at' => now(),
        ]);

        if ($participant === null && $certificate->isDirty(['starts_on', 'ends_on']) && $certificate->starts_on !== null && $certificate->ends_on !== null) {
            $certificate->date_text = self::dateRange($certificate->starts_on, $certificate->ends_on);
        }

        // A venue typed for another run or mode does not belong to this one.
        if ($training !== null && ! isset($corrections['venue']) && filled($training->location)
            && $certificate->isDirty(['training_name', 'starts_on', 'ends_on', 'mode'])) {
            $certificate->venue = (string) $training->location;
        }

        $this->write($certificate);
        $certificate->save();

        AuditLog::record(
            'CERTIFICATE_REGENERATED',
            'certificate',
            $certificate->id,
            before: $before,
            after: $certificate->only(array_keys($before)),
            detail: trim($certificate->type->label() . ' ' . $certificate->number) . ' — ' . $certificate->recipient_name,
        );
    }

    /** @return Training|null The participant's training now, or null when there is no registration to read. */
    public function assertCanRegenerate(IssuedCertificate $certificate, StaffUser $actor, ?string $mode = null): ?Training
    {
        $this->assertIssuer($actor);

        if ($certificate->participant !== null) {
            return $this->eligibleTraining($certificate->participant, $certificate->type, 'ids', 'ids');
        }

        $this->assertTrainingReady($certificate->type, $mode ?? $certificate->mode, 'ids');

        return null;
    }

    /**
     * Issue one format to people who are not registered in OTRS. All or none.
     *
     * The payment hold does not apply: OTRS has no payment record for them.
     *
     * @param  array<string, mixed>  $details  the columns of the batch
     * @param  list<list<string>>  $people  name, then position and agency if given
     */
    public function issueList(array $details, array $people, StaffUser $actor): CertificateBatch
    {
        $this->assertIssuer($actor);
        $this->assertTrainingReady($details['type'], $details['mode']);

        ignore_user_abort(true);
        set_time_limit(300);

        $written = [];

        try {
            $batch = $this->numbered(function () use ($details, $people, $actor, &$written): CertificateBatch {
                $batch = CertificateBatch::query()->create([...$details, 'issued_by' => mb_substr($actor->username, 0, 128)]);

                foreach ($people as $person) {
                    $written[] = $this->create([
                        ...$details,
                        'certificate_batch_id' => $batch->id,
                        'recipient_name'       => mb_strtoupper($person[0]),
                        'recipient_position'   => self::printable($person[1] ?? null),
                        'recipient_agency'     => self::printable($person[2] ?? null),
                        'date_text'            => self::dateRange($batch->starts_on, $batch->ends_on),
                    ], $actor)->file_path;
                }

                return $batch;
            });
        } catch (Throwable $e) {
            // The rows are undone; their files would otherwise be left with nothing pointing at them.
            foreach ($written as $path) {
                @unlink(SecureStorage::writeTargetForCertificate((string) $path));
            }

            throw $e;
        }

        AuditLog::record(
            'CERTIFICATE_LIST_ISSUED',
            'certificate_batch',
            $batch->id,
            after: ['type' => $batch->type->value, 'names' => array_column($people, 0)],
            detail: count($people) . ' × ' . $batch->type->label() . ' issued from a list for ' . $batch->training_name,
        );

        return $batch;
    }

    // --------------------------------------------------------- several at once

    /**
     * @param  Collection<int, IssuedCertificate>  $certificates
     * @return string The path of a temporary file, for the caller to delete.
     */
    public function zip(Collection $certificates): string
    {
        $files = $certificates->map(fn (IssuedCertificate $certificate): array => [$this->fileOf($certificate), $certificate->fileName()]);
        $path = (string) tempnam(sys_get_temp_dir(), 'certificates');
        $zip = new ZipArchive;
        $made = $zip->open($path, ZipArchive::OVERWRITE) === true;

        foreach ($files as [$file, $name]) {
            $made = $made && $zip->addFile($file, $name);
        }

        if (! $made || ! $zip->close()) {
            @unlink($path);

            throw new RuntimeException('The ZIP file was not written.');
        }

        AuditLog::record(
            'CERTIFICATES_DOWNLOADED',
            'certificate',
            after: ['certificates' => $certificates->modelKeys()],
            detail: $certificates->count() . ' certificate(s) downloaded as a ZIP file',
        );

        return $path;
    }

    /**
     * @param  Collection<int, IssuedCertificate>  $certificates
     * @return array{sent: int, failed: list<string>}
     */
    public function email(Collection $certificates, StaffUser $actor): array
    {
        $this->assertIssuer($actor);

        foreach ($certificates as $certificate) {
            if ($certificate->participant === null) {
                $this->refuse('ids', $certificate->certificate_batch_id === null
                    ? $certificate->recipient_name . '\'s registration was deleted, so there is no email address.'
                    : 'Certificates issued from a list have no email address.');
            }

            $this->fileOf($certificate);
        }

        // A closed tab must not stop half way with nothing recorded.
        ignore_user_abort(true);
        set_time_limit(300);

        $sent = $failed = [];
        $streak = 0;

        foreach ($certificates as $certificate) {
            if ($streak >= self::GIVE_UP_AFTER) {
                $failed[$certificate->id] = $certificate->recipient_name;

                continue;
            }

            try {
                EmailLog::send((string) $certificate->participant?->email, new CertificateIssued($certificate), $certificate->participant);
                $sent[] = $certificate->id;
                $streak = 0;
            } catch (Throwable $e) {
                Log::error('[certificates] not emailed', ['certificate' => $certificate->id, 'error' => $e->getMessage()]);
                $failed[$certificate->id] = $certificate->recipient_name;
                $streak++;

                continue;
            }

            $certificate->forceFill(['emailed_at' => now()])->save();
        }

        AuditLog::record(
            'CERTIFICATES_EMAILED',
            'certificate',
            after: ['sent' => $sent, 'failed' => array_keys($failed)],
            detail: sprintf('%d certificate(s) emailed, %d failed', count($sent), count($failed)),
        );

        return ['sent' => count($sent), 'failed' => array_values($failed)];
    }

    private function fileOf(IssuedCertificate $certificate): string
    {
        return SecureStorage::resolveCertificatePath($certificate->file_path)
            ?? $this->refuse('ids', 'The file for ' . $certificate->recipient_name . ' is missing. Regenerate it first.');
    }

    /**
     * What is printed about the person and the run.
     *
     * @return array<string, mixed>
     */
    private function details(Participant $participant, ?Training $training): array
    {
        $starts = $participant->training_start_date ?? $training?->start_date;
        $ends = $participant->training_end_date ?? $training->end_date ?? $starts;

        return [
            'recipient_name'     => $this->printedName($participant),
            'recipient_position' => self::printable($participant->positiontitle),
            'recipient_agency'   => self::printable($participant->agency_name),
            'training_name'      => (string) $participant->training,
            'starts_on'          => $starts?->toDateString(),
            'ends_on'            => $ends?->toDateString(),
            'date_text'          => $starts !== null && $ends !== null
                ? self::dateRange($starts, $ends)
                : (trim((string) $participant->date_training) ?: now('Asia/Manila')->format('j F Y')),
        ];
    }

    /** Null for a blank, and for "N/A", "None" or "-" typed only to get past a required field. */
    private static function printable(?string $value): ?string
    {
        $value = trim((string) $value);
        $bare = preg_replace('/[^\pL\pN]+/u', '', mb_strtoupper($value));

        return in_array($bare, ['', 'NA', 'NONE', 'NOTAPPLICABLE'], true) ? null : $value;
    }

    /** "JUAN D. SANTOS". A middle name of "N/A" or "-" is no middle name. */
    private function printedName(Participant $participant): string
    {
        $middle = trim((string) $participant->mname);
        $initial = preg_match('/^\pL/u', $middle) && ! in_array(mb_strtoupper($middle), ['N/A', 'NA', 'NONE'], true)
            ? mb_substr($middle, 0, 1) . '.'
            : '';

        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', "{$participant->fname} {$initial} {$participant->lname}")));
    }

    /** "3 August 2026", "3–5 August 2026", "30 July – 2 August 2026" or, across a year, both in full. */
    public static function dateRange(CarbonInterface $starts, CarbonInterface $ends): string
    {
        return match (true) {
            $starts->isSameDay($ends)                        => $starts->format('j F Y'),
            $starts->format('Y-m') === $ends->format('Y-m') => $starts->format('j') . '–' . $ends->format('j F Y'),
            $starts->year === $ends->year                    => $starts->format('j F') . ' – ' . $ends->format('j F Y'),
            default                                          => $starts->format('j F Y') . ' – ' . $ends->format('j F Y'),
        };
    }

    // ------------------------------------------------------- numbers and files

    /**
     * Hand out numbers one at a time: two people issuing together would
     * otherwise read the same last number. The row, its number and its file
     * come together or not at all.
     *
     * @template T
     *
     * @param  Closure(): T  $issue
     * @return T
     */
    private function numbered(Closure $issue): mixed
    {
        try {
            return Cache::lock('certificate-numbers', 300)->block(30, fn () => DB::transaction($issue));
        } catch (LockTimeoutException) {
            $this->refuse('type', 'Somebody else is issuing certificates right now. Please try again in a minute.');
        }
    }

    /**
     * Only inside numbered().
     *
     * @param  array<string, mixed>  $attributes
     */
    private function create(array $attributes, StaffUser $actor): IssuedCertificate
    {
        $certificate = new IssuedCertificate([
            ...$attributes,
            'token'     => bin2hex(random_bytes(32)),
            'issued_by' => mb_substr((string) $actor->username, 0, 128),
            'issued_at' => now(),
        ]);

        if ($certificate->type->provesCompletion()) {
            $certificate->number = $this->nextNumber((int) ($certificate->starts_on ?? now('Asia/Manila'))->format('Y'));
        }

        // Saved first for its id, which names the file.
        $certificate->save();
        $certificate->file_path = self::FOLDER . $certificate->id . '.pdf';
        $this->write($certificate);
        $certificate->save();

        return $certificate;
    }

    private function nextNumber(int $year): string
    {
        $prefix = config('otrs.certificates.number_prefix') . '-' . $year . '-';
        // By length first, so 100000 comes after 99999.
        $last = IssuedCertificate::query()
            ->where('number', 'like', $prefix . '%')
            ->orderByRaw('LENGTH(number) DESC')
            ->orderByDesc('number')
            ->value('number');

        return $prefix . sprintf('%05d', (int) substr((string) $last, strlen($prefix)) + 1);
    }

    /** Draws the file beside its place and moves it in, so a failure never leaves half a certificate. */
    private function write(IssuedCertificate $certificate): void
    {
        $bytes = CertificatePdf::render($certificate, CertificateSignatory::current(...));
        $target = SecureStorage::writeTargetForCertificate((string) $certificate->file_path);
        $draft = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($draft, $bytes) !== strlen($bytes) || ! rename($draft, $target)) {
            @unlink($draft);

            throw new RuntimeException('The certificate PDF was not written: ' . $certificate->file_path);
        }
    }

    // ------------------------------------------------------------------ reading

    /** HRD may open any. A field office may open those of people who are its participants now. */
    public function assertCanView(IssuedCertificate $certificate, StaffUser $actor): void
    {
        abort_unless($actor->isHrdAdmin() || ($certificate->participant !== null && $this->participants->canManage($actor, $certificate->participant)), 403);
    }

    public function resolveFor(Participant $participant, StaffUser $actor): ?string
    {
        $this->participants->assertCanManage($actor, $participant);

        return $this->earlierFile($participant);
    }

    public function hasEarlier(Participant $participant): bool
    {
        return $this->earlierFile($participant) !== null;
    }

    /** The certificate issued before the formats existed, even after a newer one took its place in `cert_file`. */
    public function earlierFile(Participant $participant): ?string
    {
        return SecureStorage::resolveCertificatePath($this->isEarlier($participant->cert_file)
            ? $participant->cert_file
            : $participant->certificates->firstWhere('earlier_file', '!==', null)?->earlier_file);
    }

    private function isEarlier(?string $certFile): bool
    {
        return filled($certFile) && ! str_starts_with($certFile, self::FOLDER);
    }

    public function recordDownload(?Participant $participant, string $realPath): void
    {
        AuditLog::record(
            'CERTIFICATE_DOWNLOADED',
            'participant',
            $participant?->id,
            detail: ($participant?->rosterName() ?? 'No registration') . ' — ' . basename($realPath),
        );
    }

    // ------------------------------------------------------------------ pathing

    /** "2026-03-02_to_2026-03-04", or just the start date — the legacy rule. */
    public static function dateFolderFor(Participant $participant): string
    {
        $start = $participant->training_start_date?->toDateString() ?? '';
        $end = $participant->training_end_date?->toDateString() ?? '';

        if ($start === '') {
            return 'undated';
        }

        return ($end !== '' && $end !== $start) ? $start . '_to_' . $end : $start;
    }

    /**
     * One safe path segment, for the folders of uploaded proofs of payment.
     *
     * Adapted from the legacy cleanFileName(), which missed the backslash and
     * let a programme name keep "..".
     */
    public static function safeSegment(string $value): string
    {
        $value = htmlspecialchars_decode($value, ENT_QUOTES);
        $value = (string) preg_replace('#[\\\\/:*?"<>|]#', '-', $value);
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $value);
        $value = (string) preg_replace('/\.{2,}/', '.', $value);
        $value = ltrim(trim($value), '.');
        $value = rtrim($value, '. ');

        return $value === '' ? 'unknown' : mb_substr($value, 0, 120);
    }
}
