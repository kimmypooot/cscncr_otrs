<?php

namespace App\Services;

use App\Http\Controllers\CollectionsReportController;
use App\Models\Participant;
use App\Models\Training;
use App\Support\Office;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

/**
 * One month, quarter or year: money, who came, people trained per pillar, and
 * which office they came through. A training belongs to the period it starts in.
 *
 * The page and the download both read this, so they cannot disagree.
 */
class PeriodReport
{
    private const NOT_RECORDED = 'Not recorded';

    private const NO_PILLAR = 'Not specified';

    private const BREAKDOWN = [
        'Sex'                      => 'gender',
        'Age'                      => 'age',
        'Person with disability'   => 'pwd',
        'Position level'           => 'position_level',
        'Status of employment'     => 'employment_status',
        'Sector'                   => 'sector',
    ];

    public function __construct(private readonly CollectionsReportController $collections) {}

    /**
     * @param  'month'|'quarter'|'year'  $period
     * @param  int  $number  The month or quarter; not used for a year.
     * @return array<string, mixed>
     */
    public function build(string $period, int $year, int $number): array
    {
        $months = match ($period) {
            'month'   => [$number],
            'quarter' => range($number * 3 - 2, $number * 3),
            default   => range(1, 12),
        };
        $from = CarbonImmutable::create($year, $months[0], 1);
        $to = CarbonImmutable::create($year, end($months), 1)->endOfMonth();

        $trainings = Training::query()
            ->whereDate('start_date', '>=', $from->toDateString())
            ->whereDate('start_date', '<=', $to->toDateString())
            ->get()->toBase();

        // Cancelled, or not going ahead for now: neither the training nor its people count.
        [$off, $trainings] = $trainings->partition(fn (Training $t): bool => in_array($t->status_trng, [Training::CYCLE_CANCELLED, Training::CYCLE_SCHEDULED], true));
        $offRuns = $off->map($this->trainingKey(...))->diff($trainings->map($this->trainingKey(...)));

        $people = Participant::query()->toBase()
            ->whereDate('training_start_date', '>=', $from->toDateString())
            ->whereDate('training_start_date', '<=', $to->toDateString())
            ->whereNotIn('status', [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED])
            ->orderBy('training_start_date')->orderBy('training')
            ->get(['id', 'email', 'location', 'training', 'training_start_date', 'training_end_date', 'status_training', ...array_values(self::BREAKDOWN)])
            ->reject(fn (stdClass $p): bool => $offRuns->contains($this->runKey($p)))->values();

        return [
            'title' => match ($period) {
                'month'   => $from->format('F Y'),
                'quarter' => 'Quarter ' . $number . ' of ' . $year . ' (' . $from->format('F') . ' to ' . $to->format('F') . ')',
                default   => (string) $year,
            },
            'trainings'    => $trainings->count(),
            'participants' => $people->count(),
            'revenue'      => $this->revenue($period === 'year' ? [null] : $months, $year),
            'pillars'      => $this->pillars($trainings, $people),
            'trained'      => $this->persons($this->completed($people)),
            'breakdown'    => $this->breakdown($people),
            'offices'      => $this->offices($people),
        ];
    }

    /**
     * The Collections figures, added up, so the two pages always agree.
     *
     * @param  list<int|null>  $months
     * @return array<string, mixed>
     */
    private function revenue(array $months, int $year): array
    {
        $rows = collect($months)->flatMap(fn (?int $month): array => $this->collections->rows($month, $year)->all());

        return $this->collections->totals($rows) + ['promissory' => (int) $rows->sum('promissory')];
    }

    /**
     * @param  Collection<int, Training>  $trainings
     * @param  Collection<int, stdClass>  $people
     * @return list<array{pillar:string, trainings:int, completions:int, persons:int}>
     */
    private function pillars(Collection $trainings, Collection $people): array
    {
        $name = fn (?Training $t): string => trim((string) $t?->pillar) ?: self::NO_PILLAR;
        $byRun = $trainings->keyBy($this->trainingKey(...));
        $conducted = $trainings->countBy($name);
        $completed = $this->completed($people)->groupBy(fn (stdClass $p): string => $name($byRun->get($this->runKey($p))));

        // Every pillar is listed, even at zero; the last row only when it holds something.
        $pillars = collect(Training::availablePillars())->merge($conducted->keys())->merge($completed->keys())
            ->reject(fn (string $pillar): bool => $pillar === self::NO_PILLAR)->unique()->values();

        if ($conducted->has(self::NO_PILLAR) || $completed->has(self::NO_PILLAR)) {
            $pillars->push(self::NO_PILLAR);
        }

        return array_values($pillars->map(fn (string $pillar): array => [
            'pillar'      => $pillar,
            'trainings'   => (int) $conducted->get($pillar, 0),
            'completions' => $completed->get($pillar, collect())->count(),
            'persons'     => $this->persons($completed->get($pillar, collect())),
        ])->all());
    }

    /**
     * @param  Collection<int, stdClass>  $people
     * @return list<array{title:string, rows:list<array{label:string, count:int}>}>
     */
    private function breakdown(Collection $people): array
    {
        $tables = [];

        foreach (self::BREAKDOWN as $title => $column) {
            $counts = $people->countBy(fn (stdClass $p): string => $column === 'age'
                ? $this->ageBand((int) $p->age)
                : (trim((string) $p->{$column}) ?: self::NOT_RECORDED));

            // Ages read in order; everything else, the largest first and the unknown last.
            $counts = $column === 'age' ? $counts->sortKeys() : $counts->sortDesc();
            $counts = $counts->sortBy(fn (int $count, string $label): bool => $label === self::NOT_RECORDED);

            $tables[] = [
                'title' => $title,
                'rows'  => array_values($counts->map(fn (int $count, string $label): array => ['label' => $label, 'count' => $count])->all()),
            ];
        }

        return $tables;
    }

    private function ageBand(int $age): string
    {
        return match (true) {
            $age < 18 || $age > 99 => self::NOT_RECORDED,
            $age < 30              => '18 to 29',
            $age < 40              => '30 to 39',
            $age < 50              => '40 to 49',
            $age < 60              => '50 to 59',
            default                => '60 and over',
        };
    }

    /**
     * One row per run, one column per office that has anyone.
     *
     * @param  Collection<int, stdClass>  $people
     * @return array{columns:list<array{code:string, label:string}>, rows:list<array{training:string, dates:string, counts:array<string, int>, total:int}>, totals:array<string, int>}
     */
    private function offices(Collection $people): array
    {
        $office = fn (stdClass $p): string => Office::normalize($p->location) ?: 'NONE';
        $totals = $people->countBy($office);
        $order = array_flip(Office::CODES);

        return [
            'columns' => array_values($totals->keys()
                ->sortBy(fn (string $code): int => $order[$code] ?? 999)
                ->map(fn (string $code): array => ['code' => $code, 'label' => $code === 'NONE' ? 'No office recorded' : Office::label($code)])
                ->all()),
            'rows' => array_values($people->groupBy($this->runKey(...))->map(fn (Collection $run): array => [
                'training' => $run[0]->training,
                'dates'    => (new Training)->forceFill(['start_date' => $run[0]->training_start_date, 'end_date' => $run[0]->training_end_date])->dateRange(),
                'counts'   => $run->countBy($office)->all(),
                'total'    => $run->count(),
            ])->all()),
            'totals' => $totals->all(),
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $people
     * @return Collection<int, stdClass>
     */
    private function completed(Collection $people): Collection
    {
        return $people->where('status_training', Participant::TRAINING_COMPLETED);
    }

    /**
     * One person once, however many trainings, by email address.
     *
     * @param  Collection<int, stdClass>  $people
     */
    private function persons(Collection $people): int
    {
        return $people->unique(fn (stdClass $p): string => mb_strtolower(trim((string) $p->email)) ?: 'registration ' . $p->id)->count();
    }

    private function trainingKey(Training $t): string
    {
        return Training::runKey($t->name, $t->start_date?->toDateString(), $t->end_date?->toDateString());
    }

    private function runKey(stdClass $p): string
    {
        return Training::runKey($p->training, $p->training_start_date, $p->training_end_date);
    }
}
