<?php

namespace App\Http\Controllers;

use App\Enums\CertificateType;
use App\Http\Requests\IssueCertificateListRequest;
use App\Models\CertificateBatch;
use App\Models\IssuedCertificate;
use App\Models\Training;
use App\Services\CertificateService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Certificates for people who are not registered in OTRS, from a pasted list. HRD only. */
class CertificateListController extends Controller
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function index(): Response
    {
        return Inertia::render('certificates/Lists', [
            'types' => array_map(fn (CertificateType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'modes' => array_values(array_filter(Training::ENTRY_MODES, $type->allowedFor(...))),
                // Online asks for the most; the others are checked again when issuing.
                'notReady' => $this->certificates->notReady($type, $type->allowedFor('Online') ? 'Online' : 'Face to Face'),
            ], CertificateType::cases()),
            'modes'     => Training::ENTRY_MODES,
            'hourTypes' => CertificateService::HOUR_TYPES,
            'batches'   => CertificateBatch::query()->withCount('certificates')->latest('id')->paginate(20)
                ->through(fn (CertificateBatch $batch): array => [...$this->summary($batch), 'count' => $batch->certificates_count]),
        ]);
    }

    public function store(IssueCertificateListRequest $request): RedirectResponse
    {
        [$type, $venue, $hours, $hourType] = $request->details();
        $batch = $this->certificates->issueList([
            'type'      => $type,
            'venue'     => $venue,
            'hours'     => $hours,
            'hour_type' => $hours === null ? null : $hourType,
            ...$request->safe(['training_name', 'starts_on', 'ends_on', 'mode']),
        ], array_values($request->people()), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $batch->certificates()->count() . ' certificate(s) issued.']);

        return to_route('certificate-lists.show', $batch);
    }

    public function show(CertificateBatch $batch): Response
    {
        return Inertia::render('certificates/ListShow', [
            'batch'        => $this->summary($batch),
            'modes'        => Training::ENTRY_MODES,
            'hourTypes'    => CertificateService::HOUR_TYPES,
            'certificates' => $batch->certificates()->orderBy('id')->get()->map(fn (IssuedCertificate $certificate): array => [
                ...$certificate->summary(),
                'name'     => $certificate->recipient_name,
                'position' => $certificate->recipient_position,
                'agency'   => $certificate->recipient_agency,
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(CertificateBatch $batch): array
    {
        return [
            'id'       => $batch->id,
            'label'    => $batch->type->label(),
            'training' => $batch->training_name,
            'dates'    => CertificateService::dateRange($batch->starts_on, $batch->ends_on),
            'issuedBy' => $batch->issued_by,
            'issuedOn' => $batch->created_at?->timezone('Asia/Manila')->format('F j, Y'),
        ];
    }
}
