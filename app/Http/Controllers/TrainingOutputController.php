<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Models\TrainingOutput;
use App\Services\SecureStorage;
use App\Services\TrainingOutputService;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/** Staff's side of training outputs. Every office reviews its own participants; HRD decides which trainings collect them. */
class TrainingOutputController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly TrainingOutputService $outputs) {}

    public function index(Request $request, Training $training): Response
    {
        $user = $request->user();
        $collecting = $training->collectsOutputs();
        $toReview = $request->boolean('review');

        $people = ! $collecting ? collect() : $this->outputs->expected($training)
            ->visibleTo($user)
            ->with('outputs')
            ->inRosterOrder()
            ->get()
            ->map(fn (Participant $p): array => ['participant' => $p, 'days' => $this->outputs->days($p, $training)]);
        $waiting = $people->filter(fn (array $row): bool => in_array(TrainingOutput::TO_REVIEW, array_column($row['days'], 'state'), true));
        $shown = $toReview ? $waiting : $people;
        $page = LengthAwarePaginator::resolveCurrentPage();

        return Inertia::render('outputs/Index', [
            'heading'     => $training->heading(),
            'collecting'  => $collecting,
            'canSwitch'   => $user->isHrdAdmin(),
            'toReview'    => $toReview,
            'counts'      => ['all' => $people->count(), 'review' => $waiting->count()],
            'officeLabel' => $user->isHrdAdmin() ? 'All offices' : Office::label($user->type),
            'people'      => (new LengthAwarePaginator(
                $shown->forPage($page, self::PER_PAGE)->map(fn (array $row): array => [
                    'id'     => $row['participant']->id,
                    'name'   => $row['participant']->rosterName(),
                    'office' => $row['participant']->officeCode(),
                    'days'   => array_map(fn (array $day): array => [
                        ...$day,
                        'url' => SecureStorage::resolveOutputPath($row['participant']->{'day' . $day['day'] . '_file'}) === null
                            ? null
                            : route('participants.file', [$row['participant'], 'day' . $day['day']]),
                    ], $row['days']),
                ])->values(),
                $shown->count(),
                self::PER_PAGE,
                $page,
                ['path' => $request->url()],
            ))->withQueryString(),
        ]);
    }

    public function collect(Request $request, Training $training): RedirectResponse
    {
        $on = $request->validate(['collecting' => ['required', 'boolean']])['collecting'];
        $this->outputs->setCollecting($training, (bool) $on, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $on ? 'Participants can now upload their outputs.' : 'Outputs are no longer collected. Files already sent are kept.']);

        return back();
    }

    public function decide(Request $request, Participant $participant, int $day): RedirectResponse
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'file'    => ['required', 'string'],
            'remark'  => ['nullable', 'required_if:approve,false', 'string', 'max:1000'],
        ], ['remark.required_if' => 'Please say what needs to be corrected. The participant will read this.']);

        $this->outputs->decide($participant, $day, $data['file'], (bool) $data['approve'], $data['remark'] ?? null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['approve'] ? 'Output approved.' : 'Output returned. The participant will be emailed.']);

        return back();
    }
}
