<?php

namespace App\Http\Controllers;

use App\Models\Speaker;
use App\Models\SpeakerRating;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\EvaluationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HRD's list of speakers, and how each has been rated. */
class SpeakerController extends Controller
{
    public function __construct(private readonly EvaluationService $evaluations) {}

    public function index(): Response
    {
        $ratings = SpeakerRating::query()->get()->groupBy('speaker_id');

        return Inertia::render('speakers/Index', [
            'speakers' => Speaker::query()->orderBy('name')->get()->map(function (Speaker $speaker) use ($ratings): array {
                $summary = $this->evaluations->summary($ratings[$speaker->id] ?? collect());

                return [...$speaker->only('id', 'name', 'position', 'organization', 'active'), 'count' => $summary['count'], 'average' => $summary['average']];
            }),
        ]);
    }

    public function show(Speaker $speaker): Response
    {
        $ratings = $this->evaluations->ratingsOf($speaker)->get();
        $trainings = Training::query()->findMany($ratings->pluck('training_id')->unique()->all())->keyBy('id');

        return Inertia::render('speakers/Show', [
            'speaker'    => ['name' => $speaker->name, 'title' => $speaker->title(), 'active' => $speaker->active],
            'statements' => EvaluationService::STATEMENTS,
            'overall'    => $this->evaluations->summary($ratings),
            'trainings'  => $ratings->groupBy('training_id')->map(fn ($group, int $id): array => [
                'id'    => $id,
                'name'  => $trainings[$id]->name ?? 'A training that was deleted',
                'dates' => isset($trainings[$id]) ? $trainings[$id]->dateRange() : null,
                'start' => isset($trainings[$id]) ? $trainings[$id]->start_date?->toDateString() : null,
                ...$this->evaluations->summary($group),
            ])->sortByDesc('start')->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $speaker = (new Speaker)->forceFill([...$this->validated($request), 'created_by' => $request->user()->username]);
        $speaker->save();
        AuditLog::record('SPEAKER_ADDED', 'speaker', $speaker->id, detail: $speaker->name);
        Inertia::flash('toast', ['type' => 'success', 'message' => $speaker->name . ' added.']);

        return back();
    }

    public function update(Request $request, Speaker $speaker): RedirectResponse
    {
        $before = $speaker->only('name', 'position', 'organization', 'active');
        $speaker->forceFill($this->validated($request, $speaker))->save();
        AuditLog::recordChange('SPEAKER_CHANGED', 'speaker', $speaker->id, $before, $speaker->only('name', 'position', 'organization', 'active'), $speaker->name);
        Inertia::flash('toast', ['type' => 'success', 'message' => $speaker->name . ' saved.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Speaker $speaker = null): array
    {
        return $request->validate([
            'name'         => ['required', 'string', 'max:160', Rule::unique('speakers')->ignore($speaker)],
            'position'     => ['nullable', 'string', 'max:160'],
            'organization' => ['nullable', 'string', 'max:160'],
            'active'       => ['required', 'boolean'],
        ], ['name.unique' => 'This Subject Matter Expert is already on the list.']);
    }
}
