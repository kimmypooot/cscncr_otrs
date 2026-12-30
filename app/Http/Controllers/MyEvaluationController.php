<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Services\EvaluationService;
use App\Services\ParticipantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The participant's side: from the code on the wall to the day's form. */
class MyEvaluationController extends Controller
{
    public function __construct(
        private readonly EvaluationService $evaluations,
        private readonly ParticipantService $participants,
    ) {}

    /** Where the printed code leads. It holds only a training and a day; who may answer is decided here. */
    public function scan(Request $request, Training $training, int $day): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            $request->session()->put('evaluating', [$training->id, $day]);

            return to_route('my-trainings.index');
        }

        $registrations = Participant::query()->registeredWith($email)->forTraining($training)->whereIn('status', Participant::HOLDS_SLOT)->get();
        $forms = $registrations->filter(fn (Participant $p): bool => $this->open($p, $training, $day) !== null);

        if ($forms->count() === 1) {
            return to_route('my-trainings.evaluation', [$forms->first(), $day]);
        }

        // The next day a form opens, for a code scanned on the wrong day.
        $next = $registrations->flatMap(fn (Participant $p): array => $this->evaluations->days($p, $training))->where('done', false)->first();

        return Inertia::render('participant/EvaluationDay', [
            'training' => $training->name,
            'day'      => $day,
            'email'    => $email,
            'people'   => $forms->map(fn (Participant $p): array => ['id' => $p->id, 'name' => $p->fullName()])->values(),
            'reason'   => match (true) {
                $registrations->isEmpty() => 'not-registered',
                $next !== null => 'other-day',
                default => 'none',
            },
            'next' => $next === null ? null : ['day' => $next['day'], 'date' => $next['date']],
        ]);
    }

    public function show(Request $request, int $participant, int $day): Response|RedirectResponse
    {
        $registration = $this->mine($request, $participant);

        if ($registration === null) {
            return to_route('my-trainings.index');
        }

        [$training, $form] = $this->form($registration, $day);
        $saved = $registration->evaluations->first(fn ($e): bool => $e->training_id === $training->id && $e->day === $day);

        return Inertia::render('participant/Evaluation', [
            'participant' => ['id' => $registration->id, 'name' => $registration->fullName()],
            'training'    => $training->name,
            'form'        => ['day' => $form['day'], 'date' => $form['date'], 'speakers' => $form['speakers']],
            'statements'  => EvaluationService::STATEMENTS,
            'questions'   => EvaluationService::QUESTIONS,
            'sections'    => EvaluationService::SECTIONS,
            'barriers'    => EvaluationService::BARRIERS,
            'saved'       => $saved === null ? null : [
                'answers' => $saved->only(EvaluationService::columns()),
                'ratings' => $saved->ratings->keyBy('speaker_id')->map->only([...array_keys(EvaluationService::STATEMENTS), 'comments']),
            ],
        ]);
    }

    public function store(Request $request, int $participant, int $day): RedirectResponse
    {
        $registration = $this->mine($request, $participant);

        if ($registration === null) {
            return to_route('my-trainings.index');
        }

        [$training, $form] = $this->form($registration, $day);
        $text = ['required', 'string', 'max:2000'];
        $scale = ['required', 'integer', 'between:1,5'];
        $rules = array_fill_keys(array_keys(EvaluationService::QUESTIONS), $text);

        foreach (EvaluationService::SECTIONS as $key => $section) {
            $rules += array_fill_keys(array_keys($section['statements']), $scale);

            if ($section['comments']) {
                $rules["{$key}_comments"] = $text;
            }
        }

        $low = collect(array_keys(EvaluationService::SECTIONS['application']['statements']))
            ->contains(fn (string $column): bool => in_array($request->integer($column), [1, 2, 3], true));

        if ($low) {
            $rules['application_barriers'] = ['required', 'array', 'list'];
            $rules['application_barriers.*'] = ['distinct', Rule::in(EvaluationService::BARRIERS)];
        }

        foreach ($form['speakers'] as $speaker) {
            foreach (array_keys(EvaluationService::STATEMENTS) as $statement) {
                $rules["ratings.{$speaker['id']}.{$statement}"] = $scale;
            }
            $rules["ratings.{$speaker['id']}.comments"] = $text;
        }

        $messages = ['required' => 'Please choose an answer.', 'application_barriers.required' => 'Please choose at least one.', 'ratings.*.comments.required' => 'Please write an answer.'];

        foreach ($rules as $field => $rule) {
            if ($rule === $text && ! str_starts_with($field, 'ratings.')) {
                $messages["{$field}.required"] = 'Please write an answer.';
            }
        }

        $data = $request->validate($rules, $messages);
        // Sent again with higher ratings, the earlier reasons no longer apply.
        $data['application_barriers'] ??= null;
        $ratings = $data['ratings'];
        unset($data['ratings']);
        $this->evaluations->submit($registration, $training, $day, $data, $ratings);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. Your evaluation has been sent.']);

        return to_route('my-trainings.index');
    }

    private function mine(Request $request, int $participant): ?Participant
    {
        $email = $request->session()->get('participant_email');

        return $email === null ? null : Participant::query()->registeredWith($email)->with('evaluations.ratings')->findOrFail($participant);
    }

    /** @return array{Training, array<string, mixed>} */
    private function form(Participant $participant, int $day): array
    {
        $training = $this->participants->trainingOf($participant);
        $form = $training === null ? null : $this->open($participant, $training, $day);
        abort_if($training === null || $form === null, 404);

        return [$training, $form];
    }

    /** @return array<string, mixed>|null */
    private function open(Participant $participant, Training $training, int $day): ?array
    {
        return collect($this->evaluations->days($participant, $training))->first(fn (array $d): bool => $d['day'] === $day && $d['open']);
    }
}
