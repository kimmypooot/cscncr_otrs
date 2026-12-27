<?php

namespace App\Http\Controllers;

use App\Enums\CertificateType;
use App\Http\Requests\IssueCertificateRequest;
use App\Models\CertificateBatch;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\Training;
use App\Rules\PrintableOnCertificate;
use App\Services\CertificateService;
use App\Services\EvaluationService;
use App\Services\SecureStorage;
use App\Services\TrainingOutputService;
use App\Support\Office;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Training certificates.
 *
 * Every signed-in office reaches the list and the files of its own participants;
 * CertificateService checks each record. Issuing is behind the 'hrd' middleware
 * and checked there again.
 */
class CertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificates, private readonly TrainingOutputService $outputs, private readonly EvaluationService $evaluations) {}

    /** Everyone who completed this training, what they have paid, and the certificates they hold. */
    public function index(Request $request, Training $training): Response
    {
        $user = $request->user();

        $rows = Participant::query()
            ->forTraining($training)
            ->visibleTo($user)
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->search($request->string('q')->toString())
            ->with('certificates')
            ->inRosterOrder()
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Participant $participant): array => [
                'id'           => $participant->id,
                'name'         => $participant->rosterName(),
                'office'       => $participant->officeCode(),
                'officeLabel'  => Office::label($participant->location),
                'payment'      => $training->statusLabel($participant->status),
                'held'         => $this->certificates->heldForPayment($participant, $training, CertificateType::Completion),
                'earlier'      => $this->certificates->hasEarlier($participant),
                'certificates' => $participant->certificates->map->summary()->all(),
            ]);

        return Inertia::render('certificates/Index', [
            'heading'  => $training->heading(),
            'training' => [
                'id'        => $training->id,
                'name'      => $training->name,
                'dateRange' => $training->dateRange(),
                'level'     => $training->level,
            ],
            'participants' => $rows,
            'filters'      => ['q' => $request->string('q')->toString()],
            // A warning only: HRD may still issue.
            'unfinishedOutputs' => $this->outputs->unfinished($training, $user),
            'unfinishedEvaluations' => $user->isHrdAdmin() ? $this->evaluations->unfinished($training) : [],
            'types'        => array_values(array_map(
                fn (CertificateType $type): array => [
                    'value'    => $type->value,
                    'label'    => $type->label(),
                    'notReady' => $user->isHrdAdmin() ? $this->certificates->notReady($type, (string) $training->mode) : null,
                ],
                array_filter(CertificateType::cases(), fn (CertificateType $type): bool => $type->allowedFor((string) $training->mode)),
            )),
            'venue'       => (string) $training->location,
            'hourTypes'   => CertificateService::HOUR_TYPES,
            'canIssue'    => $user->isHrdAdmin(),
            'officeLabel' => $user->isHrdAdmin() ? 'All offices' : Office::label($user->type),
        ]);
    }

    /** Issue one format to everyone on the training who may have it and does not. */
    public function generate(IssueCertificateRequest $request, Training $training): RedirectResponse
    {
        [$type, $venue, $hours, $hourType] = $request->details();
        $result = $this->certificates->issueForTraining($training, $type, $venue, $hours, $hourType, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => implode(' ', array_filter([
            $result['issued'] . ' certificate(s) issued.',
            $result['held'] > 0 ? $result['held'] . ' held until paid.' : null,
            $result['skipped'] > 0 ? $result['skipped'] . ' skipped: issue those one by one to see why.' : null,
            $result['remaining'] > 0 ? $result['remaining'] . ' still to do. Press the button again.' : null,
        ]))]);

        return back();
    }

    /** Issue one participant's certificate. */
    public function store(IssueCertificateRequest $request, Participant $participant): RedirectResponse
    {
        [$type, $venue, $hours, $hourType] = $request->details();
        $certificate = $this->certificates->issueFor($participant, $type, $venue, $hours, $hourType, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $type->label() . ' issued to ' . $certificate->recipient_name . '.']);

        return back();
    }

    public function file(Request $request, IssuedCertificate $certificate): StreamedResponse
    {
        $this->certificates->assertCanView($certificate, $request->user());

        return $this->pdf(SecureStorage::resolveCertificatePath($certificate->file_path), $certificate->participant, $certificate->fileName());
    }

    /**
     * A certificate issued before the formats existed. The path comes from the
     * participant's own row; nothing in the request is consulted.
     */
    public function download(Request $request, Participant $participant): StreamedResponse
    {
        return $this->pdf($this->certificates->resolveFor($participant, $request->user()), $participant);
    }

    public function zip(Request $request): BinaryFileResponse
    {
        return response()
            ->download($this->certificates->zip($this->selected($request, 200)), 'certificates.zip', ['Cache-Control' => 'private, no-store'])
            ->deleteFileAfterSend();
    }

    /** Sent while the page waits, because the server runs no queue: hence the low limit. */
    public function email(Request $request): RedirectResponse
    {
        $result = $this->certificates->email($this->selected($request, 50), $request->user());

        if ($result['sent'] > 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $result['sent'] . ' certificate(s) emailed.']);
        }

        return $result['failed'] === [] ? back() : back()->withErrors(['ids' => 'Not emailed: ' . implode(', ', $result['failed']) . '.']);
    }

    /** Redraws from the registrations as they are now, with any detail filled in here. */
    public function regenerate(Request $request): RedirectResponse
    {
        $certificates = $this->selected($request, 200);
        $text = ['nullable', 'string', 'max:254', new PrintableOnCertificate];
        $corrections = array_filter($request->validate([
            'venue'              => $text,
            'hours'              => ['nullable', 'integer', 'min:1', 'max:999'],
            'hour_type'          => ['nullable', Rule::in(CertificateService::HOUR_TYPES)],
            'recipient_name'     => $text,
            'recipient_position' => $text,
            'recipient_agency'   => $text,
            'training_name'      => $text,
            'starts_on'          => ['nullable', 'date_format:Y-m-d'],
            'ends_on'            => ['nullable', 'date_format:Y-m-d'],
            'mode'               => ['nullable', Rule::in(Training::ENTRY_MODES)],
        ]), filled(...));

        if (array_intersect_key($corrections, ['recipient_name' => 0, 'recipient_position' => 0, 'recipient_agency' => 0]) !== []
            && ($certificates->count() > 1 || $certificates->first()?->participant !== null)) {
            throw ValidationException::withMessages(['recipient_name' => $certificates->count() > 1
                ? 'Correct one person at a time.'
                : 'Correct this in the participant\'s registration, then regenerate.']);
        }

        if (isset($corrections['recipient_name'])) {
            $corrections['recipient_name'] = mb_strtoupper($corrections['recipient_name']);
        }

        $batch = $this->listToCorrect($certificates, $corrections);

        // All are checked before the first is changed.
        $certificates->each(fn (IssuedCertificate $certificate) => $this->certificates->assertCanRegenerate($certificate, $request->user(), $corrections['mode'] ?? null));
        ignore_user_abort(true);
        set_time_limit(300);
        $certificates->each(fn (IssuedCertificate $certificate) => $this->certificates->regenerate($certificate, $request->user(), $corrections));
        $batch?->update(array_diff_key($corrections, ['recipient_name' => 0, 'recipient_position' => 0, 'recipient_agency' => 0]));

        Inertia::flash('toast', ['type' => 'success', 'message' => $certificates->count() . ' certificate(s) regenerated.']);

        return back();
    }

    /**
     * The training of a pasted list is corrected for everyone on it, so its
     * certificates never disagree. A registered participant's comes from OTRS.
     *
     * @param  Collection<int, IssuedCertificate>  $certificates
     * @param  array<string, mixed>  $corrections
     * @return CertificateBatch|null The list to correct as well, if any.
     */
    private function listToCorrect(Collection $certificates, array $corrections): ?CertificateBatch
    {
        if (array_intersect_key($corrections, ['training_name' => 0, 'starts_on' => 0, 'ends_on' => 0, 'mode' => 0]) === []) {
            return null;
        }

        $batch = $certificates->first()?->batch;

        if ($batch === null || $certificates->contains('certificate_batch_id', '!==', $batch->id)) {
            throw ValidationException::withMessages(['training_name' => 'Correct this in the training itself, then regenerate.']);
        }

        if ($batch->certificates()->count() !== $certificates->count()) {
            throw ValidationException::withMessages(['training_name' => 'Select everyone on the list to correct its training, dates or mode.']);
        }

        if (($corrections['ends_on'] ?? $batch->ends_on->toDateString()) < ($corrections['starts_on'] ?? $batch->starts_on->toDateString())) {
            throw ValidationException::withMessages(['ends_on' => 'The last day cannot be before the first day.']);
        }

        return $batch;
    }

    /** @return Collection<int, IssuedCertificate> Every one checked: a single foreign id refuses them all. */
    private function selected(Request $request, int $max): Collection
    {
        $ids = array_unique($request->validate(
            ['ids' => ['required', 'array', 'max:' . $max], 'ids.*' => ['integer']],
            ['ids.required' => 'Select at least one certificate.', 'ids.max' => 'Select up to ' . $max . ' certificates at a time.'],
        )['ids']);
        $certificates = IssuedCertificate::query()->with('participant')->whereKey($ids)->orderBy('recipient_name')->orderBy('id')->get();

        abort_if($certificates->count() !== count($ids), 404);
        $certificates->each(fn (IssuedCertificate $certificate) => $this->certificates->assertCanView($certificate, $request->user()));

        return $certificates;
    }

    private function pdf(?string $realPath, ?Participant $participant, ?string $name = null): StreamedResponse
    {
        abort_if($realPath === null, 404, 'No certificate has been issued for this participant.');

        $this->certificates->recordDownload($participant, $realPath);

        return response()->streamDownload(
            function () use ($realPath): void {
                readfile($realPath);
            },
            $name ?? basename($realPath),
            ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
            // Fourth argument, because streamDownload builds Content-Disposition itself.
            'inline',
        );
    }
}
