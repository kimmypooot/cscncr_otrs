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

    /**
     * The rest of that form, asked once a day. Columns of evaluations are
     * "{section}_{statement}", and "{section}_comments" where it asks for comments.
     */
    public const SECTIONS = [
        'design' => ['title' => 'Design', 'comments' => true, 'statements' => [
            'design_objectives' => 'I understood the learning objectives',
            'design_needs'      => 'The learning objectives are aligned with my learning needs',
            'design_relevance'  => 'The new knowledge/skills I learned are highly relevant to my work',
            'design_pace'       => 'I am comfortable with the pace of the program/course',
        ]],
        'materials' => ['title' => 'Training Materials and Methodologies', 'comments' => true, 'statements' => [
            'materials_clear'      => 'The training materials are clear and appropriate for me',
            'materials_methods'    => 'The methodologies facilitated my learnings',
            'materials_activities' => 'The activities during the session kept me engaged',
            'materials_platform'   => 'The platform used was accessible and easy to use for me',
        ]],
        'administration' => ['title' => 'Administration', 'comments' => true, 'statements' => [
            'administration_environment'   => 'The learning environment is conducive for my learning',
            'administration_information'   => 'I received the training information ahead of the training date',
            'administration_needs'         => "Training administrators attended to participants' and SME needs",
            'administration_communication' => 'The training administrator communicated with me in a professional manner',
        ]],
        'application' => ['title' => 'Application', 'comments' => false, 'statements' => [
            'application_confidence' => 'I am confident that I can apply my learnings from this session to perform my job',
            'application_commitment' => 'I can commit to apply the learnings',
        ]],
    ];

    /** Asked when either statement on application is rated 3 or lower. */
    public const BARRIERS = [
        'I do not have the necessary knowledge and skills.',
        'I do not have a clear picture of what is expected of me.',
        'I have other higher priorities.',
        'I do not have the necessary resources to do it.',
        'I do not have the human support to do it.',
    ];

    /** The keys are columns of evaluations. */
    public const QUESTIONS = [
        'learned'           => 'What are the things you have learned in this session that are relevant to your line of work?',
        'liked_most'        => 'What parts of the session did you like the most?',
        'needs_improvement' => 'What needs to be improved?',
        'suggestions'       => 'What specific topics or skills would you like to see covered in future training programs or courses? Please specify any particular areas of interest or professional development needs you have.',
    ];

    /** @return list<string> Every column of evaluations a participant fills in. */
    public static function columns(): array
    {
        $columns = [...array_keys(self::QUESTIONS), 'application_barriers'];

        foreach (self::SECTIONS as $key => $section) {
            $columns = [...$columns, ...array_keys($section['statements']), ...($section['comments'] ? ["{$key}_comments"] : [])];
        }

        return $columns;
    }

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
     * @param  array<string, mixed>  $answers  By column of `evaluations`.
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
            'sections' => collect(self::SECTIONS)->map(fn (array $section, string $key): array => [
                'title'      => $section['title'],
                'statements' => $section['statements'],
                ...$this->summary($evaluations->whereNotNull(array_key_first($section['statements'])), $section['statements'], "{$key}_comments"),
            ])->values()->all(),
            'barriers' => array_map(fn (string $barrier): array => [
                'barrier' => $barrier,
                'count'   => $evaluations->filter(fn (Evaluation $e): bool => in_array($barrier, $e->application_barriers ?? [], true))->count(),
            ], self::BARRIERS),
            'answers' => collect(self::QUESTIONS)->map(fn (string $question, string $column): array => [
                'question' => $question,
                'answers'  => $evaluations->filter(fn (Evaluation $e): bool => (string) $e->{$column} !== '')
                    ->map(fn (Evaluation $e): array => ['day' => $e->day, 'text' => $e->{$column}])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, covariant SpeakerRating|Evaluation>  $ratings
     * @param  array<string, string>  $statements
     * @return array{count:int, average:?float, averages:array<string, ?float>, comments:list<string>}
     */
    public function summary(Collection $ratings, array $statements = self::STATEMENTS, string $comments = 'comments'): array
    {
        $averages = collect($statements)->map(fn (string $statement, string $column): ?float => $ratings->avg($column));

        return [
            'count'    => $ratings->count(),
            'average'  => $averages->avg(),
            'averages' => $averages->all(),
            'comments' => array_values($ratings->pluck($comments)->filter()->all()),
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
