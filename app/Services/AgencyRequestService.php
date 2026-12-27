<?php

namespace App\Services;

use App\Enums\AgencyFileKind;
use App\Enums\AgencyRequestStatus as Status;
use App\Mail\AgencyRequestUpdate;
use App\Models\AgencyRequest;
use App\Models\AgencyRequestFile;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** An agency asks for its own training, and HRD and the agency exchange papers until it is paid. */
class AgencyRequestService
{
    /** @param  array<string, mixed>  $data  Validated: agency, title, dates, venue, people. */
    public function submit(string $email, string $name, array $data, UploadedFile $letter): AgencyRequest
    {
        $request = $this->withFiles([AgencyFileKind::Letter->value => $letter], function (Closure $attach) use ($email, $name, $data): AgencyRequest {
            $request = AgencyRequest::forceCreate([...$data, 'email' => $email, 'requester_name' => $name, 'status' => Status::Pending]);
            $attach($request);

            return $request;
        });
        $this->log($request, 'AGENCY_REQUEST_SENT', 'participant');

        return $request;
    }

    /** Who in HRD handles it. Later calls only change the name. */
    public function handle(AgencyRequest $request, string $name): AgencyRequest
    {
        $first = false;
        $request = $this->change($request, Status::open(), 'AGENCY_REQUEST_HANDLER', function (AgencyRequest $locked) use ($name, &$first): array {
            $first = $locked->status === Status::Pending;

            return ['handled_by' => $name, ...($first ? ['status' => Status::Review] : [])];
        });

        if ($first) {
            AgencyRequestUpdate::sendLater($request, "Handled by: {$name}");
        }

        return $request;
    }

    /** The Office of the Regional Director was told. Refused twice, so nobody tells them twice. */
    public function ordTold(AgencyRequest $request): AgencyRequest
    {
        return $this->change($request, Status::open(), 'AGENCY_REQUEST_ORD_TOLD', fn (AgencyRequest $locked): array => $locked->ord_told_at !== null
            ? throw ValidationException::withMessages(['status' => 'The Regional Director\'s office was already told.'])
            : ['ord_told_at' => now()]);
    }

    /** HRD added the training itself in Manage Trainings; from here it waits for the agency. */
    public function trainingAdded(AgencyRequest $request): AgencyRequest
    {
        return $this->change($request, [Status::Confirmed], 'AGENCY_REQUEST_TRAINING_ADDED', fn (AgencyRequest $locked): array => ['training_added_at' => $locked->training_added_at ?? now()]);
    }

    public function sendRequirements(AgencyRequest $request, string $text, UploadedFile $response, ?UploadedFile $form): AgencyRequest
    {
        $request = $this->change(
            $request,
            [Status::Review],
            'AGENCY_REQUEST_REQUIREMENTS',
            fn (): array => ['requirements' => $text, 'status' => Status::Requirements],
            array_filter([AgencyFileKind::Response->value => $response, AgencyFileKind::Form->value => $form]),
        );
        AgencyRequestUpdate::sendLater($request, $text);

        return $request;
    }

    /** @param  array{confirmed_start:string, confirmed_end:string, confirmed_venue:string}  $data */
    public function confirm(AgencyRequest $request, array $data, UploadedFile $signed): AgencyRequest
    {
        return $this->change(
            $request,
            [Status::Requirements],
            'AGENCY_REQUEST_CONFIRMED',
            fn (): array => [...$data, 'status' => Status::Confirmed],
            [AgencyFileKind::SignedForm->value => $signed],
            'participant',
        );
    }

    /** One paper after the training. Agencies gather these over days, so each is kept as it comes. */
    public function addDocument(AgencyRequest $request, AgencyFileKind $kind, UploadedFile $file, ?string $amount): AgencyRequest
    {
        return $this->change(
            $request,
            [Status::Confirmed],
            'AGENCY_REQUEST_DOCUMENT',
            fn (AgencyRequest $locked): array => [
                'documents_complete_at' => $locked->missing() === [] ? $locked->documents_complete_at ?? now() : null,
                ...($kind === AgencyFileKind::Payment ? ['payment_amount' => $amount] : []),
            ],
            [$kind->value => $file],
            'participant',
        );
    }

    /** HRD checked the payment and the papers. */
    public function complete(AgencyRequest $request): AgencyRequest
    {
        $request = $this->change($request, [Status::Confirmed], 'AGENCY_REQUEST_COMPLETED', fn (AgencyRequest $locked): array => $locked->missing() !== []
            ? throw ValidationException::withMessages(['status' => 'The agency has not sent all the documents yet.'])
            : ['status' => Status::Completed]);
        AgencyRequestUpdate::sendLater($request);

        return $request;
    }

    public function decline(AgencyRequest $request, string $reason): AgencyRequest
    {
        $request = $this->change($request, Status::open(), 'AGENCY_REQUEST_DECLINED', fn (): array => ['status' => Status::Declined, 'reason' => $reason]);
        AgencyRequestUpdate::sendLater($request, "Reason: {$reason}");

        return $request;
    }

    /** The agency's own way out, until it confirms. */
    public function cancel(AgencyRequest $request, string $reason): AgencyRequest
    {
        return $this->change($request, [Status::Pending, Status::Review, Status::Requirements], 'AGENCY_REQUEST_CANCELLED', fn (): array => ['status' => Status::Cancelled, 'reason' => $reason], by: 'participant');
    }

    /**
     * What both sides read. `$hrd` adds what only the office is told.
     *
     * @return array<string, mixed>
     */
    public function present(AgencyRequest $request, bool $hrd): array
    {
        return [
            'id'          => $request->id,
            'agency'      => $request->agency,
            'title'       => $request->title,
            'dates'       => RegistrationService::formatTrainingDate($request->start_date->toDateString(), $request->end_date->toDateString()),
            'starts'      => $request->start_date->toDateString(),
            'ends'        => $request->end_date->toDateString(),
            'venue'       => $request->venue,
            'people'      => $request->people,
            'status'      => $request->status->value,
            'label'       => $request->status->label(),
            'message'     => $request->status->message(),
            'handledBy'   => $request->handled_by,
            'requirements' => $request->requirements,
            'confirmed'   => $request->confirmed_start === null || $request->confirmed_end === null ? null : [
                'dates' => RegistrationService::formatTrainingDate($request->confirmed_start->toDateString(), $request->confirmed_end->toDateString()),
                'venue' => $request->confirmed_venue,
            ],
            'amount'  => $request->payment_amount,
            'reason'  => $request->reason,
            'asked'   => $this->day($request->created_at),
            'missing' => $request->status === Status::Confirmed ? array_map(fn (AgencyFileKind $kind): string => $kind->label(), $request->missing()) : [],
            'files'   => $request->files->map(fn (AgencyRequestFile $file): array => [
                'id'    => $file->id,
                'label' => $file->kind->label(),
                'name'  => $file->original_name,
                'at'    => $this->day($file->created_at),
            ])->values()->all(),
            ...($hrd ? [
                'name'          => $request->requester_name,
                'email'         => $request->email,
                'ordTold'       => $request->ord_told_at === null ? null : $this->day($request->ord_told_at),
                'trainingAdded' => $request->training_added_at !== null,
            ] : []),
        ];
    }

    /** The caller has already checked who is asking. */
    public function download(AgencyRequestFile $file): BinaryFileResponse
    {
        $path = SecureStorage::resolveDocumentFilePath($file->file_path);
        abort_if($path === null, 404, 'That file is no longer available.');

        $response = response()->file($path, ['Content-Type' => SecureStorage::mimeTypeFor($path), 'X-Content-Type-Options' => 'nosniff']);
        $name = str_replace(['/', '\\'], '_', $file->original_name);
        $response->setContentDisposition('inline', $name, (string) preg_replace('/[^\w.-]/', '_', $name));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * Every move after the first: only from the given statuses, checked under a lock.
     *
     * @param  list<Status>  $from
     * @param  Closure(AgencyRequest): array<string, mixed>  $changes  Run after the files are attached.
     * @param  array<string, UploadedFile>  $files  By kind.
     */
    private function change(AgencyRequest $request, array $from, string $action, Closure $changes, array $files = [], ?string $by = null): AgencyRequest
    {
        $before = [];
        $changed = $this->withFiles($files, function (Closure $attach) use ($request, $from, $changes, &$before): AgencyRequest {
            $locked = AgencyRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => "This request is now {$locked->status->label()}, so this can no longer be done. Please open it again."]);
            }

            $attach($locked);
            $before = $locked->getAttributes();
            $locked->forceFill($changes($locked))->save();

            return $locked;
        });
        $new = Arr::except($changed->getChanges(), 'updated_at');
        $this->log($changed, $action, $by, Arr::only($before, array_keys($new)), $new);

        return $changed;
    }

    /**
     * Stores the files, then runs the work in one transaction; a failure leaves none of them behind.
     *
     * @param  array<string, UploadedFile>  $files  By kind.
     * @param  Closure(Closure(AgencyRequest): void): AgencyRequest  $work
     */
    private function withFiles(array $files, Closure $work): AgencyRequest
    {
        $stored = [];

        try {
            foreach ($files as $kind => $file) {
                $path = 'documents/agency-requests/' . now('Asia/Manila')->format('Ymd_His') . '_' . Str::lower(Str::random(16)) . '.' . strtolower($file->getClientOriginalExtension());
                $original = mb_substr($file->getClientOriginalName(), 0, 254);
                $target = SecureStorage::writeTargetForDocumentFile($path);
                $file->move(dirname($target), basename($target));
                $stored[] = ['kind' => $kind, 'file_path' => $path, 'original_name' => $original, 'target' => $target];
            }

            return DB::transaction(fn (): AgencyRequest => $work(function (AgencyRequest $request) use ($stored): void {
                foreach ($stored as $file) {
                    AgencyRequestFile::forceCreate([...Arr::except($file, 'target'), 'agency_request_id' => $request->id]);
                }
                $request->load('files');
            }));
        } catch (Throwable $e) {
            foreach ($stored as $file) {
                @unlink($file['target']);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function log(AgencyRequest $request, string $action, ?string $by, ?array $before = null, ?array $after = null): void
    {
        AuditLog::record($action, 'agency_request', $request->id, $before, $after, "{$request->title}, for {$request->agency}", $by);
    }

    private function day(CarbonImmutable $at): string
    {
        return $at->timezone('Asia/Manila')->format('F j, Y');
    }
}
