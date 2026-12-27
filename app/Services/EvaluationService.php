<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\Participant;
use App\Models\Speaker;
use App\Models\SpeakerRating;
use App\Models\StaffUser;
use App\Models\Training;
use App\Models\TrainingSpeaker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Speakers and what participants say about them.
 *
 * A speaker who continues the next day is rated once, on the last day of the
 * stretch, so nobody is asked about half a session.
 *
 * @phpstan-type Due array{id:int, name:string, title:?string, topic:?string, days:list<int>}
 * @phpstan-type Day array{day:int, date:string, open:bool, done:bool, speakers:list<Due>}
 */
class EvaluationService
{
    /** The Commission's evaluation form. The keys are columns of speaker_ratings. */
    public const STATEMENTS = [
        'knowledge'   => 'My knowledge about the topic has improved because of the expertise of the Subject Matter Expert',
        'interaction' => 'The Subject Matter Expert encouraged my interaction and participation',
        'engagement'  => 'The style of the Subject Matter Expert kept me engaged throughout the session',
        'pace'        => 'The Subject Matter Expert discussed the topics based on my learning pace',
    ];

    /** The keys are columns of evaluations. */
    public const QUESTIONS = [
        'learned'           => 'What are the things you have learned in this session that are relevant to your line of work?',
        'liked_most'        => 'What parts of the session did you like the most?',
        'needs_improvement' => 'What needs to be improved?',
        'suggestions'       => 'Do you have other comments or suggestions?',
    ];

    /** @return array<int, list<Due>> Who is rated at the end of which day. */
    public function due(Training $training): array
    {
        $last = count(AttendanceService::dates($training));
        $due = [];

        foreach (TrainingSpeaker::query()->with('speaker')->where('training_id', $training->id)->orderBy('id')->get() as $row) {
            // The training may have become shorter since.
            $days = array_values(array_filter($row->days, fn (int $day): bool => $day <= $last));
            sort($days);
            $stretch = [];

            foreach ($days as $i => $day) {
                $stretch[] = $day;

                if (($days[$i + 1] ?? null) !== $day + 1) {
                    $due[$day][] = ['id' => $row->speaker_id, 'name' => $row->speaker->name, 'title' => $row->speaker->title(), 'topic' => $row->topic, 'days' => $stretch];
                    $stretch = [];
                }
            }
        }

        ksort($due);

        return $due;
    }

    /**
     * @param  array<int, list<Due>>|null  $due  Already read, for a whole list of participants.
     * @return list<Day>
     */
    public function days(Participant $participant, Training $training, ?array $due = null): array
    {
        if (! in_array($participant->status, Participant::HOLDS_SLOT, true)) {
            return [];
        }

        $dates = AttendanceService::dates($training);
        $today = now('Asia/Manila')->toDateString();
        $days = [];

        foreach ($due ?? $this->due($training) as $day => $speakers) {
            $speakers = array_values(array_filter($speakers, fn (array $speaker): bool => $this->saw($participant, $speaker['days'])));

            if ($speakers === []) {
                continue;
            }

            $rated = $participant->evaluations
                ->first(fn (Evaluation $e): bool => $e->training_id === $training->id && $e->day === $day)
                ?->ratings->pluck('speaker_id')->all() ?? [];
            $days[] = [
                'day'      => $day,
                'date'     => $dates[$day - 1]->format('F j, Y'),
                'open'     => $dates[$day - 1]->toDateString() <= $today,
                'done'     => array_diff(array_column($speakers, 'id'), $rated) === [],
                'speakers' => $speakers,
            ];
        }

        return $days;
    }

    /** @param  list<int>  $days */
    private function saw(Participant $participant, array $days): bool
    {
        foreach ($days as $day) {
            if (! in_array(AttendanceService::read($participant->{'day' . $day . '_status'})['status'], ['Absent', 'Excused'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, ?string>  $answers  By column of `evaluations`.
     * @param  array<int, array<string, int|string|null>>  $ratings  By speaker.
     */
    public function submit(Participant $participant, Training $training, int $day, array $answers, array $ratings): void
    {
        DB::transaction(function () use ($participant, $training, $day, $answers, $ratings): void {
            // Pressed twice, the second waits and then replaces the first.
            Participant::query()->lockForUpdate()->findOrFail($participant->id);

            $evaluation = Evaluation::query()->updateOrCreate(['participant_id' => $participant->id, 'training_id' => $training->id, 'day' => $day], $answers);

            foreach ($ratings as $speaker => $rating) {
                SpeakerRating::query()->updateOrCreate(['evaluation_id' => $evaluation->id, 'speaker_id' => $speaker], $rating);
            }
        });
    }

    /** @param  list<array{speaker_id:int, topic:?string, days:list<int>}>  $rows */
    public function assign(Training $training, array $rows, StaffUser $actor): void
    {
        $names = fn (): string => TrainingSpeaker::query()->with('speaker')->where('training_id', $training->id)->orderBy('id')->get()
            ->map(fn (TrainingSpeaker $row): string => $row->speaker->name . ' (day ' . implode(', ', $row->days) . ')')->implode('; ');
        $before = $names();

        DB::transaction(function () use ($training, $rows): void {
            TrainingSpeaker::query()->where('training_id', $training->id)->whereNotIn('speaker_id', array_column($rows, 'speaker_id'))->delete();

            foreach ($rows as $row) {
                TrainingSpeaker::query()->updateOrCreate(['training_id' => $training->id, 'speaker_id' => $row['speaker_id']], ['topic' => $row['topic'], 'days' => $row['days']]);
            }
        });

        AuditLog::recordChange('TRAINING_SPEAKERS_CHANGED', 'training', $training->id, ['speakers' => $before], ['speakers' => $names()], $training->name);
    }

    /** @return Collection<int, Participant> Everyone who may answer, with what they answered. */
    private function audience(Training $training): Collection
    {
        return Participant::query()->forTraining($training)->whereIn('status', Participant::HOLDS_SLOT)->with('evaluations.ratings')->inRosterOrder()->get()->toBase();
    }

    /** @return array<string, mixed> */
    public function results(Training $training): array
    {
        $due = $this->due($training);
        $people = $this->audience($training)->map(fn (Participant $p): array => $this->days($p, $training, $due));
        $evaluations = Evaluation::query()->with('ratings')->where('training_id', $training->id)->orderBy('id')->get();
        // Somebody taken off the training keeps the ratings already given.
        $topics = TrainingSpeaker::query()->where('training_id', $training->id)->pluck('topic', 'speaker_id');
        $ratings = $evaluations->flatMap(fn (Evaluation $e) => $e->ratings)->groupBy('speaker_id');
        $speakers = Speaker::query()->findMany($ratings->keys()->merge($topics->keys())->unique()->all())->sortBy('name');

        return [
            'days' => array_map(function (int $day) use ($people): array {
                $asked = $people->map(fn (array $days) => collect($days)->firstWhere('day', $day))->filter();

                return ['day' => $day, 'asked' => $asked->count(), 'answered' => $asked->where('done', true)->count()];
            }, array_keys($due)),
            'speakers' => $speakers->map(fn (Speaker $speaker): array => [
                'id'    => $speaker->id,
                'name'  => $speaker->name,
                'topic' => $topics[$speaker->id] ?? null,
                ...$this->summary($ratings[$speaker->id] ?? collect()),
            ])->values()->all(),
            'answers' => collect(self::QUESTIONS)->map(fn (string $question, string $column): array => [
                'question' => $question,
                'answers'  => $evaluations->filter(fn (Evaluation $e): bool => (string) $e->{$column} !== '')
                    ->map(fn (Evaluation $e): array => ['day' => $e->day, 'text' => $e->{$column}])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, SpeakerRating>  $ratings
     * @return array{count:int, average:?float, averages:array<string, ?float>, comments:list<string>}
     */
    public function summary(Collection $ratings): array
    {
        $averages = collect(self::STATEMENTS)->map(fn (string $statement, string $column): ?float => $ratings->avg($column));

        return [
            'count'    => $ratings->count(),
            'average'  => $averages->avg(),
            'averages' => $averages->all(),
            'comments' => array_values($ratings->pluck('comments')->filter()->all()),
        ];
    }

    /** @return list<array{name:string, days:string}> Completed people who still have a form to answer. */
    public function unfinished(Training $training): array
    {
        $due = $this->due($training);

        if ($due === []) {
            return [];
        }

        return array_values($this->audience($training)
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->map(fn (Participant $p): array => [
                'name' => $p->rosterName(),
                'days' => implode(', ', array_column(array_filter($this->days($p, $training, $due), fn (array $d): bool => $d['open'] && ! $d['done']), 'day')),
            ])
            ->filter(fn (array $row): bool => $row['days'] !== '')
            ->map(fn (array $row): array => ['name' => $row['name'], 'days' => 'Day ' . $row['days']])
            ->all());
    }

    /** @return Builder<SpeakerRating> With the training and day each rating belongs to. */
    public function ratingsOf(Speaker $speaker): Builder
    {
        return SpeakerRating::query()
            ->join('evaluations', 'evaluations.id', '=', 'speaker_ratings.evaluation_id')
            ->where('speaker_id', $speaker->id)
            ->select('speaker_ratings.*', 'evaluations.training_id');
    }
}
