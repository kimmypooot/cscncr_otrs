<?php

namespace App\Http\Controllers;

use App\Enums\AgencyFileKind;
use App\Models\AgencyRequest;
use App\Models\AgencyRequestFile;
use App\Models\ParticipantProfile;
use App\Services\AgencyRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The agency's side: someone with a participant account asks on its behalf. Only the account that asked can open a request. */
class MyAgencyRequestController extends Controller
{
    /** What an agency may ask for. The actual place is given when it returns the signed form. */
    private const VENUES = ['Online', 'Face-to-Face'];

    public function __construct(private readonly AgencyRequestService $requests) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $profile = $this->profile($request);

        // My Trainings sends them on to log in, set a password or fill in a profile.
        return $profile === [] ? to_route('my-trainings.index') : Inertia::render('participant/AgencyRequests', [
            'requests' => $this->mine($request)->with('files')->latest('id')->get()
                ->map(fn (AgencyRequest $agencyRequest): array => $this->requests->present($agencyRequest, false)),
            'agency' => $profile['agency_name'] ?? '',
            'venues' => self::VENUES,
            'kinds'  => array_map(fn (AgencyFileKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], AgencyFileKind::afterTraining()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);

        if ($profile === []) {
            return to_route('my-trainings.index');
        }

        $data = $request->validate([
            'agency'     => ['required', 'string', 'max:255'],
            'title'      => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . now('Asia/Manila')->toDateString()],
            'end_date'   => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'venue'      => ['required', Rule::in(self::VENUES)],
            'people'     => ['required', 'integer', 'min:1', 'max:10000'],
            'letter'     => AgencyRequestController::file(),
        ], [
            'agency.required'           => 'Please enter the name of your agency.',
            'title.required'            => 'Please enter the training you want.',
            'start_date.required'       => 'Please choose the first day.',
            'start_date.after_or_equal' => 'The first day cannot be in the past.',
            'end_date.required'         => 'Please choose the last day.',
            'end_date.after_or_equal'   => 'The last day cannot be before the first day.',
            'venue.*'                   => 'Please choose the venue.',
            'people.*'                  => 'Please enter a number from 1 to 10,000.',
            'letter.required'           => 'Please attach the letter of request.',
            ...AgencyRequestController::fileMessages('letter'),
        ]);
        unset($data['letter']);

        $name = trim(($profile['fname'] ?? '') . ' ' . ($profile['lname'] ?? ''));
        $this->requests->submit($request->session()->get('participant_email'), $name, $data, $request->file('letter'));

        return $this->done('Your request has been sent to HRD.');
    }

    public function confirm(Request $request, int $agencyRequest): RedirectResponse
    {
        $mine = $this->mine($request)->findOrFail($agencyRequest);
        $data = $request->validate([
            'confirmed_start' => ['required', 'date_format:Y-m-d'],
            'confirmed_end'   => ['required', 'date_format:Y-m-d', 'after_or_equal:confirmed_start'],
            'confirmed_venue' => ['required', 'string', 'max:255'],
            'signed_form'     => AgencyRequestController::file(),
        ], [
            'confirmed_start.required'     => 'Please choose the first day.',
            'confirmed_end.required'       => 'Please choose the last day.',
            'confirmed_end.after_or_equal' => 'The last day cannot be before the first day.',
            'confirmed_venue.required'     => 'Please enter the venue.',
            'signed_form.required'         => 'Please attach the signed confirmation form.',
            ...AgencyRequestController::fileMessages('signed_form'),
        ]);

        $this->requests->confirm($mine, [
            'confirmed_start' => $data['confirmed_start'],
            'confirmed_end'   => $data['confirmed_end'],
            'confirmed_venue' => $data['confirmed_venue'],
        ], $request->file('signed_form'));

        return $this->done('Your confirmation has been sent.');
    }

    public function document(Request $request, int $agencyRequest): RedirectResponse
    {
        $mine = $this->mine($request)->findOrFail($agencyRequest);
        $data = $request->validate([
            'kind'     => ['required', Rule::enum(AgencyFileKind::class)->only(AgencyFileKind::afterTraining())],
            'amount'   => ['nullable', 'required_if:kind,' . AgencyFileKind::Payment->value, ...RefundController::AMOUNT],
            'document' => AgencyRequestController::file(),
        ], [
            'kind.*'            => 'Please choose which document this is.',
            'document.required' => 'Please attach the document.',
            ...RefundController::MESSAGES,
            ...AgencyRequestController::fileMessages('document'),
        ]);

        $this->requests->addDocument($mine, AgencyFileKind::from($data['kind']), $request->file('document'), isset($data['amount']) ? (string) $data['amount'] : null);

        return $this->done('Your document has been sent.');
    }

    public function cancel(Request $request, int $agencyRequest): RedirectResponse
    {
        $mine = $this->mine($request)->findOrFail($agencyRequest);
        $this->requests->cancel($mine, $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Please tell us why.'])['reason']);

        return $this->done('Your request has been cancelled.');
    }

    public function download(Request $request, int $file): SymfonyResponse
    {
        return $this->requests->download(AgencyRequestFile::query()->whereIn('agency_request_id', $this->mine($request)->select('id'))->findOrFail($file));
    }

    /** @return Builder<AgencyRequest> Nobody's when no one is logged in. */
    private function mine(Request $request): Builder
    {
        return AgencyRequest::query()->where('email', (string) $request->session()->get('participant_email'));
    }

    /** @return array<string, mixed> Empty when not logged in, or the account is not finished. */
    private function profile(Request $request): array
    {
        $email = $request->session()->get('participant_email');

        return $email === null || ParticipantProfile::passwordHash($email) === null ? [] : ParticipantProfile::valuesFor($email);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('my-trainings.agency-requests.index');
    }
}
