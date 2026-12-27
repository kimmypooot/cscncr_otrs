<?php

namespace App\Http\Controllers;

use App\Models\Speaker;
use App\Models\Training;
use App\Models\TrainingSpeaker;
use App\Services\AttendanceService;
use App\Services\EvaluationService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HRD's side of one training's evaluations: its speakers, its daily codes and the answers. */
class EvaluationController extends Controller
{
    public function __construct(private readonly EvaluationService $evaluations) {}

    public function index(Training $training): Response
    {
        $assigned = TrainingSpeaker::query()->where('training_id', $training->id)->orderBy('id')->get();

        return Inertia::render('evaluations/Index', [
            'heading'    => $training->heading(),
            'days'       => $this->days($training),
            'assigned'   => $assigned->map->only('speaker_id', 'topic', 'days'),
            'speakers'   => Speaker::query()->where('active', true)->orWhereIn('id', $assigned->pluck('speaker_id'))->orderBy('name')->get()
                ->map(fn (Speaker $s): array => ['id' => $s->id, 'name' => $s->name, 'title' => $s->title()]),
            'statements' => EvaluationService::STATEMENTS,
            'results'    => $this->evaluations->results($training),
        ]);
    }

    public function assign(Request $request, Training $training): RedirectResponse
    {
        $assigned = TrainingSpeaker::query()->where('training_id', $training->id)->pluck('speaker_id')->all();
        $data = $request->validate([
            'speakers'              => ['present', 'array', 'list', 'max:30'],
            'speakers.*.speaker_id' => ['required', 'integer', 'distinct', Rule::exists('speakers', 'id')->where(fn ($q) => $q->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $assigned)))],
            'speakers.*.topic'      => ['nullable', 'string', 'max:255'],
            'speakers.*.days'       => ['required', 'array', 'list'],
            'speakers.*.days.*'     => ['integer', 'between:1,' . max(1, count(AttendanceService::dates($training)))],
        ], [
            'speakers.*.speaker_id.required' => 'Please choose a Subject Matter Expert.',
            'speakers.*.speaker_id.distinct' => 'This Subject Matter Expert is already on the list.',
            'speakers.*.speaker_id.exists'   => 'Please choose a Subject Matter Expert.',
            'speakers.*.days.required'       => 'Please choose at least one day.',
        ]);

        $rows = [];

        foreach ($data['speakers'] as $row) {
            $days = array_unique(array_map(intval(...), $row['days']));
            sort($days);
            $rows[] = ['speaker_id' => (int) $row['speaker_id'], 'topic' => $row['topic'] ?? null, 'days' => $days];
        }

        $this->evaluations->assign($training, $rows, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Subject Matter Experts saved.']);

        return back();
    }

    /** One code for each day that has a form, to print or to show in the room. */
    public function codes(Training $training, QrCodeService $qr): Response
    {
        $due = $this->evaluations->due($training);
        abort_if($due === [], 404);

        return Inertia::render('evaluations/Codes', [
            'heading' => $training->heading(),
            'codes'   => collect($this->days($training))->filter(fn (array $day): bool => isset($due[$day['day']]))->map(fn (array $day): array => [
                ...$day,
                'speakers' => array_column($due[$day['day']], 'name'),
                'url'      => $url = route('evaluate', [$training->id, $day['day']]),
                'qr'       => $qr->buildSvg($url),
            ])->values(),
        ]);
    }

    /** @return list<array{day:int, label:string}> */
    private function days(Training $training): array
    {
        $days = [];

        foreach (AttendanceService::dates($training) as $i => $date) {
            $days[] = ['day' => $i + 1, 'label' => $date->format('F j')];
        }

        return $days;
    }
}
