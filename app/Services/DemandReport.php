<?php

namespace App\Services;

use App\Models\AgencyRequest;
use App\Models\Participant;
use App\Models\SlotRequest;
use App\Models\Training;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Which trainings people want, and how many could not get in, for the trainings
 * that start in one year. The page and the download both read this.
 */
class DemandReport
{
    /** Filled this far, a training counts as in high demand. */
    private const NEARLY_FULL = 90;

    /** @return array<string, mixed> */
    public function build(int $year): array
    {
        $runs = Training::query()->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31 23:59:59"])->get();
        $people = Participant::query()->toBase()
            ->whereBetween('training_start_date', ["{$year}-01-01", "{$year}-12-31 23:59:59"])
            ->selectRaw('training, SUM(CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END) as registered, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled', [
                Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED, Participant::STATUS_CANCELLED,
            ])
            ->groupBy('training')->get()->keyBy(fn (stdClass $row): string => $this->key($row->training));
        $slots = SlotRequest::query()->whereIn('training_id', $runs->pluck('id'))->get()->groupBy('training_id');

        $trainings = $runs->groupBy(fn (Training $t): string => $this->key($t->name))->map(function (Collection $runs, string $key) use ($people, $slots): array {
            $requests = $runs->flatMap(fn (Training $t): Collection => $slots->get($t->id, collect()));
            // Slots reserved for a group are not people waiting.
            $waited = $requests->whereNull('invited_by');
            $registered = (int) ($people->get($key)->registered ?? 0);
            $offered = $registered + (int) $runs->sum('slots') + $requests->where('status', SlotRequest::OFFERED)->count();
            $missed = $waited->where('status', '!=', SlotRequest::REGISTERED)->count();
            $filled = $offered === 0 ? null : (int) floor($registered / $offered * 100);

            return [
                'training'   => $runs[0]->name,
                'runs'       => $runs->count(),
                'registered' => $registered,
                'cancelled'  => (int) ($people->get($key)->cancelled ?? 0),
                'offered'    => $offered,
                'filled'     => $filled,
                'waited'     => $waited->count(),
                'missed'     => $missed,
                'high'       => $missed > 0 || ($registered > 0 && $filled >= self::NEARLY_FULL),
            ];
        })->sort(fn (array $a, array $b): int => [$b['missed'], $b['registered'], $a['training']] <=> [$a['missed'], $a['registered'], $b['training']])->values();

        $asked = AgencyRequest::query()->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31 23:59:59"])->orderBy('id')->get()
            ->groupBy(fn (AgencyRequest $r): string => $this->key($r->title))
            ->map(fn (Collection $group): array => [
                'title'    => $group[0]->title,
                'requests' => $group->count(),
                'people'   => (int) $group->sum('people'),
                'agencies' => $group->pluck('agency')->unique(fn (string $agency): string => $this->key($agency))->implode('; '),
            ])->sortByDesc('requests')->values();

        return [
            'year'      => $year,
            'trainings' => $trainings->all(),
            'asked'     => $asked->all(),
            'totals'    => [
                'registered' => $trainings->sum('registered'),
                'waited'     => $trainings->sum('waited'),
                'missed'     => $trainings->sum('missed'),
                'requests'   => $asked->sum('requests'),
            ],
        ];
    }

    private function key(?string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $name)));
    }
}
