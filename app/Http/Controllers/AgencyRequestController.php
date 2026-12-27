<?php

namespace App\Http\Controllers;

use App\Enums\AgencyRequestStatus;
use App\Models\AgencyRequest;
use App\Models\AgencyRequestFile;
use App\Rules\OutputFile;
use App\Services\AgencyRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** HRD's side of agencies asking for their own training. */
class AgencyRequestController extends Controller
{
    public function __construct(private readonly AgencyRequestService $requests) {}

    /** @return list<mixed> */
    public static function file(string $need = 'required'): array
    {
        return ['bail', $need, 'file', 'max:10240', new OutputFile];
    }

    /** @return array<string, string> */
    public static function fileMessages(string $field): array
    {
        return [
            "{$field}.max"      => 'The file is larger than 10 MB. Please send a smaller one.',
            "{$field}.uploaded" => 'The file could not be received. It may be too large; the limit is 10 MB.',
        ];
    }

    public function index(Request $request): Response
    {
        $show = $request->string('show')->toString();
        $show = in_array($show, ['agency', 'closed'], true) ? $show : '';

        return Inertia::render('agency-requests/Index', [
            'show'     => $show,
            'requests' => AgencyRequest::query()
                ->with('files')
                ->when($show === '', fn ($query) => $query->waitingForHrd())
                ->when($show === 'agency', fn ($query) => $query->waitingForAgency())
                ->when($show === 'closed', fn ($query) => $query->whereNotIn('status', AgencyRequestStatus::open()))
                // Whoever has waited longest first; of those finished, the latest.
                ->orderBy('id', $show === 'closed' ? 'desc' : 'asc')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (AgencyRequest $agencyRequest): array => $this->requests->present($agencyRequest, true)),
        ]);
    }

    public function handle(Request $request, AgencyRequest $agencyRequest): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:160']], ['name.required' => 'Enter the name of whoever will handle it.'])['name'];

        return $this->done($this->requests->handle($agencyRequest, $name), "is handled by {$name}");
    }

    public function ordTold(AgencyRequest $agencyRequest): RedirectResponse
    {
        return $this->done($this->requests->ordTold($agencyRequest), 'is marked as told to the Regional Director\'s office');
    }

    public function trainingAdded(AgencyRequest $agencyRequest): RedirectResponse
    {
        return $this->done($this->requests->trainingAdded($agencyRequest), 'now waits for the agency\'s documents');
    }

    public function requirements(Request $request, AgencyRequest $agencyRequest): RedirectResponse
    {
        $data = $request->validate([
            'requirements' => ['required', 'string', 'max:5000'],
            'response'     => self::file(),
            'form'         => self::file('nullable'),
        ], [
            'requirements.required' => 'Write what the agency needs to do or send.',
            'requirements.max'      => 'Please keep it within 5,000 characters.',
            'response.required'     => 'Attach the response letter.',
            ...self::fileMessages('response'),
            ...self::fileMessages('form'),
        ]);

        return $this->done($this->requests->sendRequirements($agencyRequest, $data['requirements'], $request->file('response'), $request->file('form')), 'was sent to the agency');
    }

    public function complete(AgencyRequest $agencyRequest): RedirectResponse
    {
        return $this->done($this->requests->complete($agencyRequest), 'is completed');
    }

    public function decline(Request $request, AgencyRequest $agencyRequest): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Please say why, so the agency knows.'])['reason'];

        return $this->done($this->requests->decline($agencyRequest, $reason), 'is declined');
    }

    public function download(AgencyRequestFile $file): BinaryFileResponse
    {
        return $this->requests->download($file);
    }

    private function done(AgencyRequest $request, string $what): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => "Request no. {$request->id} {$what}."]);

        return back();
    }
}
