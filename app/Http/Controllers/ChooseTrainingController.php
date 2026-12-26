<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Services\ScannerService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Sidebar links to work that belongs to one training: first, which training? */
class ChooseTrainingController extends Controller
{
    /** Outputs and certificates are finished some weeks after a training. */
    private const RECENT_DAYS = 90;

    public function attendance(): Response
    {
        return $this->page('attendance', $this->trainings()->filter(fn (Training $t): bool => ScannerService::worksUntil($t)?->isFuture() ?? false));
    }

    /** HRD can also start collecting. An office sees the page only once that is on. */
    public function outputs(Request $request): Response
    {
        $collecting = DB::table('output_trainings')->pluck('training_id')->all();

        return $this->page(
            'outputs',
            $this->trainings()->filter(fn (Training $t): bool => $request->user()->isHrdAdmin() || in_array($t->id, $collecting)),
            fn (Training $t): ?string => in_array($t->id, $collecting) ? 'Collecting' : null,
        );
    }

    public function certificates(): Response
    {
        return $this->page('certificates', $this->trainings());
    }

    public function evaluations(): Response
    {
        $ready = DB::table('training_speakers')->distinct()->pluck('training_id')->all();

        return $this->page('evaluations', $this->trainings(), fn (Training $t): ?string => in_array($t->id, $ready) ? 'Speakers set' : null);
    }

    public function participants(): Response
    {
        return $this->page('participants', $this->trainings());
    }

    /** @return Collection<int, Training> The one nearest to today first. */
    private function trainings(): Collection
    {
        $today = CarbonImmutable::parse(now('Asia/Manila')->toDateString());

        return Training::query()
            ->whereDate('end_date', '>=', $today->subDays(self::RECENT_DAYS)->toDateString())
            ->get()
            ->sortBy(fn (Training $t): float => match (true) {
                $t->start_date > $today => $today->diffInDays($t->start_date),
                $t->end_date < $today   => $t->end_date->diffInDays($today),
                default                 => 0,
            });
    }

    /**
     * @param  Collection<int, Training>  $trainings
     * @param  (callable(Training): ?string)|null  $note
     */
    private function page(string $for, Collection $trainings, ?callable $note = null): Response
    {
        $today = now('Asia/Manila')->toDateString();

        return Inertia::render('choose/Training', [
            'for'       => $for,
            'trainings' => $trainings->values()->map(fn (Training $t): array => [
                'id'      => $t->id,
                'name'    => $t->name,
                'dates'   => $t->dateRange(),
                'details' => implode(', ', array_filter([$t->mode, $t->location])),
                'today'   => $t->start_date?->toDateString() <= $today && $t->end_date?->toDateString() >= $today,
                'note'    => $note === null ? null : $note($t),
            ]),
        ]);
    }
}
