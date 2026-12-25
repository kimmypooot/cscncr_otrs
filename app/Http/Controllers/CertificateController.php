<?php

namespace App\Http\Controllers;

use App\Enums\CertificateType;
use App\Http\Requests\IssueCertificateRequest;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\Training;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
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
    public function __construct(private readonly CertificateService $certificates) {}

    /** Everyone who completed this training, what they have paid, and the certificates they hold. */
    public function index(Request $request, Training $training): Response
    {
        $user = $request->user();

        $rows = Participant::query()
            ->forTraining($training)
            ->visibleTo($user)
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->with('certificates')
            ->inRosterOrder()
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Participant $participant): array => [
                'id'           => $participant->id,
                'name'         => $participant->rosterName(),
                'office'       => $participant->officeCode(),
                'officeLabel'  => Office::label($participant->location),
                'payment'      => $participant->status,
                'held'         => $this->certificates->heldForPayment($participant, $training, CertificateType::Completion),
                'earlier'      => $this->certificates->hasEarlier($participant),
                'certificates' => $participant->certificates->map->summary()->all(),
            ]);

        return Inertia::render('certificates/Index', [
            'training' => [
                'id'        => $training->id,
                'name'      => $training->name,
                'dateRange' => $training->dateRange(),
                'level'     => $training->level,
            ],
            'participants' => $rows,
            'types'        => array_values(array_map(
                fn (CertificateType $type): array => ['value' => $type->value, 'label' => $type->label()],
                array_filter(CertificateType::cases(), fn (CertificateType $type): bool => $type->allowedFor((string) $training->mode)),
            )),
            'venue'       => (string) $training->location,
            'hourTypes'   => CertificateService::HOUR_TYPES,
            'canIssue'    => $user->isHrdAdmin(),
            'notReady'    => $user->isHrdAdmin() ? $this->certificates->notReady((string) $training->mode) : null,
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
