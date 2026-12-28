<?php

namespace App\Services;

use App\Models\AgencyRequest;
use App\Models\Evaluation;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Speaker;
use App\Models\StaffUser;
use App\Models\Training;
use App\Support\Office;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes what was made while trying the system out, before it opens to the public.
 *
 * Only records added since SINCE can be listed or deleted, so everything brought
 * over from the old system is out of reach whatever a request asks for. Nothing here
 * decides what is a test: HRD ticks each one.
 *
 * Uploaded files stay in secure storage and each record is copied to the activity log.
 *
 * TEMPORARY. To remove it: this class, TestRecordController, routes/test-records.php
 * (and its line in bootstrap/app.php), pages/test-records, its line in AppSidebar.vue,
 * TestRecordTest, and its lines in HrdOnlyAccessTest and NoHardCodedPathsTest.
 *
 * @phpstan-type Details array{lines: list<string>, with: string|null, added: string|null, url: string|null}
 * @phpstan-type Item array{key: string, title: string, lines: list<string>, with: string|null, added: string|null, url: string|null}
 * @phpstan-type Section array{kind: string, title: string, text: string, items: list<Item>}
 */
class TestRecordService
{
    /** The day the public site moved to this system. */
    public const SINCE = '2026-12-23 00:00:00';

    /** In the order they are deleted: a training goes only once its registrations have. */
    public const KINDS = ['certificate', 'evaluation', 'registration', 'training', 'account', 'agency-request', 'speaker'];

    /** Everything kept about one registration, by its `participant_id`. */
    private const OF_REGISTRATION = [
        'withdrawal_requests', 'training_outputs', 'supervisory_documents', 'camera_checks', 'email_logs', 'participant_notifications',
    ];

    private const OF_TRAINING = ['training_speakers', 'output_trainings', 'attendance_scanners', 'camera_checks'];

    public function __construct(
        private readonly ParticipantService $participants,
        private readonly TrainingService $trainings,
        private readonly SlotService $slots,
    ) {}

    /** @return list<Section> */
    public function sections(): array
    {
        return [
            $this->section('registration', 'Registrations', 'Their slots go back to the training.'),
            $this->section('training', 'Trainings', 'Unpublish a training first, and delete its registrations with it.'),
            $this->section('account', 'Participant accounts', 'The log-in and saved profile. Registrations under the email address stay.'),
            $this->section('certificate', 'Certificates', 'The registration stays. The QR code printed on the certificate stops working.'),
            $this->section('evaluation', 'Evaluations', 'The answers and the speaker ratings given with them.'),
            $this->section('agency-request', 'Agency requests', 'The request and the list of its papers.'),
            $this->section('speaker', 'Speakers', 'Only those no longer on a training and with no ratings left.'),
        ];
    }

    /**
     * Deletes each one by itself, so one that is refused does not stop the rest.
     *
     * @param  list<string>  $keys  "kind:id", as listed.
     * @return array{deleted: int, refused: list<string>}
     */
    public function delete(array $keys, StaffUser $actor): array
    {
        abort_unless($actor->isHrdAdmin(), 403);

        $picked = [];

        foreach (array_unique($keys) as $key) {
            [$kind, $id] = explode(':', $key, 2);
            $picked[$kind][] = (int) $id;
        }

        $deleted = 0;
        $refused = [];

        foreach (self::KINDS as $kind) {
            foreach ($picked[$kind] ?? [] as $id) {
                $record = $this->query($kind)->find($id);

                if ($record === null) {
                    $refused[] = 'One of the records is no longer on this list.';

                    continue;
                }

                try {
                    DB::transaction(fn () => $this->deleteOne($record, $actor));
                    $deleted++;
                } catch (ValidationException $e) {
                    $refused[] = $this->nameOf($record) . ': ' . $e->getMessage();
                }
            }
        }

        return ['deleted' => $deleted, 'refused' => array_values(array_unique($refused))];
    }

    // ------------------------------------------------------------- finding

    /** @return Builder<covariant Model> The only records this page may touch. */
    private function query(string $kind): Builder
    {
        return match ($kind) {
            // Text, but always "Y-m-d H:i:s", so it compares as a date does.
            'registration'   => Participant::query()->where('timereg', '>=', self::SINCE),
            // `trainings` keeps no date of its own.
            'training'       => Training::query()->whereIn('id', $this->createdTrainings()),
            'account'        => ParticipantProfile::query()->where('created_at', '>=', self::SINCE),
            'certificate'    => IssuedCertificate::query()->where('created_at', '>=', self::SINCE),
            'evaluation'     => Evaluation::query()->where('created_at', '>=', self::SINCE),
            'agency-request' => AgencyRequest::query()->where('created_at', '>=', self::SINCE),
            'speaker'        => Speaker::query()->where('created_at', '>=', self::SINCE),
            default          => abort(404),
        };
    }

    /** @return list<int> */
    private function createdTrainings(): array
    {
        return array_values(DB::table('audit_log')
            ->where('action', 'TRAINING_CREATED')
            ->where('created_at', '>=', self::SINCE)
            ->pluck('entity_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /** @return Section */
    private function section(string $kind, string $title, string $text): array
    {
        $items = [];

        foreach ($this->query($kind)->orderByDesc('id')->get() as $record) {
            $items[] = ['key' => $kind . ':' . $record->getKey(), 'title' => $this->nameOf($record), ...$this->describe($record)];
        }

        return compact('kind', 'title', 'text', 'items');
    }

    /** @return Details */
    private function describe(Model $record): array
    {
        return match (true) {
            $record instanceof Participant        => $this->registration($record),
            $record instanceof Training           => $this->training($record),
            $record instanceof ParticipantProfile => $this->account($record),
            $record instanceof IssuedCertificate  => $this->certificate($record),
            $record instanceof Evaluation         => $this->evaluation($record),
            $record instanceof AgencyRequest      => $this->agencyRequest($record),
            $record instanceof Speaker            => $this->speaker($record),
            default                               => abort(404),
        };
    }

    /** @return Details */
    private function registration(Participant $participant): array
    {
        $with = array_filter([
            $this->count($participant->certificates()->count(), 'certificate'),
            $this->count($participant->evaluations()->count(), 'evaluation'),
            $this->count($participant->outputs()->count(), 'training output'),
            $this->count($participant->refunds()->count(), 'refund request'),
            $this->count($participant->mailedReceipts()->count(), 'mailed receipt'),
        ]);

        return [
            'lines' => [$participant->training, $participant->email, Office::label($participant->location) . ', ' . $participant->status],
            'with'  => $with === [] ? null : 'Also deletes ' . implode(', ', $with) . '.',
            // Written in Manila time, unlike every other date here.
            'added' => $this->day(CarbonImmutable::parse($participant->timereg, 'Asia/Manila')),
            'url'   => route('participants.show', $participant),
        ];
    }

    /** @return Details */
    private function training(Training $training): array
    {
        $registrations = $this->trainings->registrationCount($training);

        return [
            'lines' => [
                (string) $training->dateRange(),
                ($training->isPublished() ? 'Published' : 'Not published') . ', ' . ($this->count($registrations, 'registration') ?? 'no registrations'),
            ],
            'with'  => null,
            'added' => null,
            'url'   => route('programmes.edit', $training),
        ];
    }

    /** @return Details */
    private function account(ParticipantProfile $profile): array
    {
        $registrations = Participant::query()->registeredWith(mb_strtolower(trim($profile->email)))->count();

        return [
            'lines' => [
                trim(($profile->data['fname'] ?? '') . ' ' . ($profile->data['lname'] ?? '')) ?: 'No name saved',
                $this->count($registrations, 'registration') ?? 'No registrations',
            ],
            'with'  => null,
            'added' => $this->day($profile->created_at),
            'url'   => null,
        ];
    }

    /** @return Details */
    private function certificate(IssuedCertificate $certificate): array
    {
        $older = $certificate->participant !== null && $certificate->participant->timereg < self::SINCE;

        return [
            'lines' => array_values(array_filter([
                $certificate->type->label() . ($certificate->number === null ? '' : ' ' . $certificate->number),
                $certificate->training_name,
                $older ? 'For a registration from the old system, which stays.' : null,
            ])),
            'with'  => null,
            'added' => $this->day($certificate->created_at),
            'url'   => $certificate->participant === null ? null : route('participants.show', $certificate->participant),
        ];
    }

    /** @return Details */
    private function evaluation(Evaluation $evaluation): array
    {
        return [
            'lines' => [
                Training::query()->find($evaluation->training_id)->name ?? 'A training that was deleted',
                'Day ' . $evaluation->day,
            ],
            'with'  => null,
            'added' => $this->day($evaluation->getAttribute('created_at')),
            'url'   => null,
        ];
    }

    /** @return Details */
    private function agencyRequest(AgencyRequest $request): array
    {
        return [
            'lines' => [$request->agency, $request->requester_name . ', ' . $request->email],
            'with'  => null,
            'added' => $this->day($request->created_at),
            'url'   => null,
        ];
    }

    /** @return Details */
    private function speaker(Speaker $speaker): array
    {
        return [
            'lines' => $speaker->title() === null ? [] : [$speaker->title()],
            'with'  => null,
            'added' => $this->day($speaker->getAttribute('created_at')),
            'url'   => route('speakers.show', $speaker),
        ];
    }

    private function nameOf(Model $record): string
    {
        return match (true) {
            $record instanceof Participant        => $record->fullName(),
            $record instanceof Training           => $record->name,
            $record instanceof ParticipantProfile => $record->email,
            $record instanceof IssuedCertificate  => $record->recipient_name,
            $record instanceof Evaluation         => Participant::query()->find($record->participant_id)?->fullName() ?? 'A participant who was deleted',
            $record instanceof AgencyRequest      => $record->title,
            $record instanceof Speaker            => $record->name,
            default                               => '',
        };
    }

    private function count(int $count, string $what): ?string
    {
        return $count === 0 ? null : $count . ' ' . $what . ($count === 1 ? '' : 's');
    }

    private function day(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : CarbonImmutable::instance($time)->setTimezone('Asia/Manila')->format('M j, Y, g:i A');
    }

    // ------------------------------------------------------------ deleting

    private function deleteOne(Model $record, StaffUser $actor): void
    {
        match (true) {
            $record instanceof Participant        => $this->deleteRegistration($record, $actor),
            $record instanceof Training           => $this->deleteTraining($record, $actor),
            $record instanceof ParticipantProfile => $this->deleteAccount($record, $actor),
            $record instanceof IssuedCertificate  => $this->deleteCertificate($record),
            $record instanceof Evaluation         => $this->deleteEvaluation($record),
            $record instanceof AgencyRequest      => $this->deleteAgencyRequest($record),
            $record instanceof Speaker            => $this->deleteSpeaker($record),
            default                               => abort(404),
        };
    }

    private function deleteRegistration(Participant $participant, StaffUser $actor): void
    {
        $id = $participant->id;
        $run = $this->participants->trainingOf($participant);

        $participant->certificates()->get()->each($this->deleteCertificate(...));
        $participant->evaluations()->get()->each($this->deleteEvaluation(...));

        // Before its withdrawal requests: they say whether the slot was already given back.
        $this->participants->delete($participant, $actor);

        $gone = [
            ...$this->takeWithSteps('refund_requests', 'refund_steps', 'refund_request_id', $id),
            ...$this->takeWithSteps('mailed_receipts', 'mailed_receipt_steps', 'mailed_receipt_id', $id),
        ];

        foreach (self::OF_REGISTRATION as $table) {
            $gone[$table] = $this->take($table, 'participant_id', [$id]);
        }

        if ($run !== null) {
            SlotRequest::query()
                ->where('training_id', $run->id)
                ->where('email', mb_strtolower(trim($participant->email)))
                ->where('status', SlotRequest::REGISTERED)
                ->delete();
        }

        $this->record('participant', $id, array_filter($gone), 'What was kept about a test registration: ' . $participant->fullName());
    }

    private function deleteTraining(Training $training, StaffUser $actor): void
    {
        $id = $training->id;

        // Refuses one that is published or still has registrations.
        $this->trainings->delete($training, $actor);

        Evaluation::query()->where('training_id', $id)->get()->each($this->deleteEvaluation(...));

        $gone = [];

        foreach (self::OF_TRAINING as $table) {
            $gone[$table] = $this->take($table, 'training_id', [$id]);
        }

        $this->record('training', $id, array_filter($gone), 'What was kept about a test training: ' . $training->name);
    }

    private function deleteAccount(ParticipantProfile $profile, StaffUser $actor): void
    {
        $requests = SlotRequest::query()->where('email', mb_strtolower(trim($profile->email)));

        // Gives a held slot back to its training.
        (clone $requests)->open()->get()->each(fn (SlotRequest $request) => $this->slots->leave($request, $actor));
        $requests->delete();

        $profile->delete();
        $this->record('participant_profile', $profile->id, $profile->getAttributes(), 'Test account: ' . $profile->email);
    }

    private function deleteCertificate(IssuedCertificate $certificate): void
    {
        $participant = $certificate->participant;
        $batch = $certificate->batch;

        $certificate->delete();

        if ($participant !== null) {
            $this->forgetCertificate($participant, $certificate);
        }

        if ($batch !== null && ! IssuedCertificate::query()->where('certificate_batch_id', $batch->id)->exists()) {
            $batch->delete();
        }

        $this->record('certificate', $certificate->id, $certificate->getAttributes(), 'Test certificate: ' . $certificate->recipient_name);
    }

    /** Puts back the certificate this one took the place of, if there was one. */
    private function forgetCertificate(Participant $participant, IssuedCertificate $certificate): void
    {
        $left = $participant->certificates()->get()->filter(fn (IssuedCertificate $c): bool => $c->type->provesCompletion())->last();

        if ($certificate->earlier_file !== null && $left !== null && $left->earlier_file === null) {
            $left->forceFill(['earlier_file' => $certificate->earlier_file])->save();
        }

        if ($certificate->file_path !== null && $participant->cert_file === $certificate->file_path) {
            $participant->forceFill(['cert_file' => $left->file_path ?? $certificate->earlier_file ?? ''])->save();
        }
    }

    private function deleteEvaluation(Evaluation $evaluation): void
    {
        $ratings = $this->take('speaker_ratings', 'evaluation_id', [$evaluation->id]);
        $evaluation->delete();

        $this->record('evaluation', $evaluation->id, [...$evaluation->getAttributes(), 'ratings' => $ratings], 'Test evaluation');
    }

    private function deleteAgencyRequest(AgencyRequest $request): void
    {
        $files = $this->take('agency_request_files', 'agency_request_id', [$request->id]);
        $request->delete();

        $this->record('agency_request', $request->id, [...$request->getAttributes(), 'files' => $files], 'Test agency request: ' . $request->title);
    }

    private function deleteSpeaker(Speaker $speaker): void
    {
        foreach (['training_speakers' => 'still on a training', 'speaker_ratings' => 'still rated in an evaluation'] as $table => $why) {
            if (DB::table($table)->where('speaker_id', $speaker->id)->exists()) {
                throw ValidationException::withMessages(['speaker' => "This speaker is {$why}. Delete that first."]);
            }
        }

        $speaker->delete();
        $this->record('speaker', $speaker->id, $speaker->getAttributes(), 'Test speaker: ' . $speaker->name);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function takeWithSteps(string $table, string $stepTable, string $column, int $participantId): array
    {
        $rows = $this->take($table, 'participant_id', [$participantId]);

        return [$table => $rows, $stepTable => $this->take($stepTable, $column, array_column($rows, 'id'))];
    }

    /**
     * Deletes the rows and returns what they were.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function take(string $table, string $column, array $ids): array
    {
        $rows = DB::table($table)->whereIn($column, $ids);
        $was = array_values($rows->get()->map(fn (object $row): array => (array) $row)->all());
        $rows->delete();

        return $was;
    }

    /** @param  array<string, mixed>  $before */
    private function record(string $type, int $id, array $before, string $detail): void
    {
        if ($before !== []) {
            AuditLog::record('TEST_RECORD_DELETED', $type, $id, before: $before, detail: $detail);
        }
    }
}
