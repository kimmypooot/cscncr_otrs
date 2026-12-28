<?php

namespace App\Http\Controllers;

use App\Support\SiteVisits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/** HRD's view of how many people visited the site. */
class VisitorController extends Controller
{
    public function __invoke(): Response
    {
        SiteVisits::save();

        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $first = $today->startOfMonth()->subMonths(11);
        $counts = Schema::hasTable('site_visits')
            ? DB::table('site_visits')->where('day', '>=', $first->toDateString())->pluck('visits', 'day')
                ->mapWithKeys(fn ($visits, $day): array => [substr((string) $day, 0, 10) => (int) $visits])
            : collect();
        $inMonth = fn (CarbonImmutable $month): int => (int) $counts
            ->filter(fn (int $visits, string $day): bool => str_starts_with($day, $month->format('Y-m')))->sum();

        return Inertia::render('visitors/Index', [
            'figures' => SiteVisits::record(count: false),
            'month'   => $inMonth($today),
            'months'  => array_map(fn (int $i): array => [
                'label' => $first->addMonths($i)->format('M Y'),
                'count' => $inMonth($first->addMonths($i)),
            ], range(0, 11)),
            'days' => array_map(fn (int $i): array => [
                'label' => $today->subDays($i)->format('l, j F Y'),
                'count' => $counts[$today->subDays($i)->toDateString()] ?? 0,
            ], range(0, 29)),
        ]);
    }
}
