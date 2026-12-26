<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report of Collections. Port of admin/hrd/report-collections.php and
 * fetch_report_collections.php.
 *
 * Programme fee times head count, as in the legacy report, less the 20%
 * PRIME-HRM discount, which that report ignores: the two totals differ by the
 * `discountAmount` in `notes`. No peso amount is stored per participant, so the
 * fee is the training's fee today. `notes` counts what the figures leave out.
 */
class CollectionsReportController extends Controller
{
    public function index(Request $request): Response
    {
        [$month, $year] = $this->period($request);
        $rows = $this->rows($month, $year);

        return Inertia::render('collections/Index', [
            'rows'    => $rows,
            'totals'  => $this->totals($rows),
            'filters' => ['month' => $month, 'year' => $year],
            'years'   => $this->years(),
            'notes'   => [
                'promissory' => $rows->sum('promissory'),
                'discounted' => $rows->sum('discounted'),
                'discountAmount' => $rows->sum('discountAmount'),
                'withoutFee' => $rows->where('feeKnown', false)->sum(fn (array $r) => $r['pending'] + $r['paid']),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$month, $year] = $this->period($request);
        $rows = $this->rows($month, $year);
        $totals = $this->totals($rows);
        $name = 'report-of-collections-' . ($year ?? 'all-years') . ($month ? sprintf('-%02d', $month) : '') . '.csv';

        return response()->streamDownload(function () use ($rows, $totals): void {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('The download could not be opened.');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as ANSI without it.
            $put = fn (array $line) => fputcsv($out, $line, escape: '');
            $money = fn (float $amount) => number_format($amount, 2, '.', '');

            $put(['Training Name', 'Date of Conduct', 'Pending', 'Pending Amount', 'Paid', 'Paid Amount']);

            foreach ($rows as $r) {
                $put([$r['training'], $r['dates'], $r['pending'], $money($r['pendingAmount']), $r['paid'], $money($r['paidAmount'])]);
            }

            $put(['TOTAL', '', $totals['pending'], $money($totals['pendingAmount']), $totals['paid'], $money($totals['paidAmount'])]);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Month and year, null meaning "all". The year defaults to the current one
     * only when absent: an explicitly empty ?year= is a request for all years.
     *
     * @return array{?int, ?int}
     */
    private function period(Request $request): array
    {
        $month = $request->integer('month');
        $year = $request->has('year') ? $request->integer('year') : now()->year;

        return [
            $month >= 1 && $month <= 12 ? $month : null,
            $year >= 2000 && $year <= 2100 ? $year : null,
        ];
    }

    /** @return Collection<int, covariant array<string, mixed>> */
    private function rows(?int $month, ?int $year): Collection
    {
        $count = 'SUM(CASE WHEN p.status = ? THEN 1 ELSE 0 END)';
        $discounted = "SUM(CASE WHEN p.status = ? AND p.prime_hrm_discount = 'Yes' THEN 1 ELSE 0 END)";

        return DB::table('participants as p')
            ->select('p.training', 'p.training_start_date', 'p.training_end_date')
            // A subquery, not the legacy LEFT JOIN: two programmes sharing a
            // name and dates would double every head count through a join.
            ->selectSub(
                fn (Builder $q) => $q->from('trainings as t')
                    ->selectRaw('MAX(t.fee)')
                    ->whereColumn('t.name', 'p.training')
                    ->whereColumn('t.start_date', 'p.training_start_date')
                    ->whereColumn('t.end_date', 'p.training_end_date'),
                'fee',
            )
            ->selectRaw("$count as pending", [Participant::STATUS_PENDING])
            ->selectRaw("$count as paid", [Participant::STATUS_PAID])
            ->selectRaw("$count as promissory", [Participant::STATUS_PROMISSORY_NOTE])
            ->selectRaw("$discounted as pending_discounted", [Participant::STATUS_PENDING])
            ->selectRaw("$discounted as paid_discounted", [Participant::STATUS_PAID])
            ->when($year, fn (Builder $q) => $q->whereYear('p.training_start_date', $year))
            ->when($month, fn (Builder $q) => $q->whereMonth('p.training_start_date', $month))
            ->groupBy('p.training', 'p.training_start_date', 'p.training_end_date')
            ->orderByDesc('p.training_start_date')
            ->orderBy('p.training')
            ->get()
            ->map(function (object $row): array {
                $fee = Training::feeAmount($row->fee);
                $pendingAmount = Training::amountDue($fee, (int) $row->pending, (int) $row->pending_discounted);
                $paidAmount = Training::amountDue($fee, (int) $row->paid, (int) $row->paid_discounted);

                return [
                    'training'      => $row->training,
                    'dates'         => $this->dates($row->training_start_date, $row->training_end_date),
                    'pending'       => (int) $row->pending,
                    'pendingAmount' => $pendingAmount,
                    'paid'          => (int) $row->paid,
                    'paidAmount'    => $paidAmount,
                    'promissory'    => (int) $row->promissory,
                    'discounted'    => $row->pending_discounted + $row->paid_discounted,
                    'discountAmount' => $fee * ($row->pending + $row->paid) - $pendingAmount - $paidAmount,
                    'feeKnown'      => $row->fee !== null,
                ];
            });
    }

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $rows
     * @return array{pending:int, pendingAmount:float, paid:int, paidAmount:float}
     */
    private function totals(Collection $rows): array
    {
        return [
            'pending'       => (int) $rows->sum('pending'),
            'pendingAmount' => (float) $rows->sum('pendingAmount'),
            'paid'          => (int) $rows->sum('paid'),
            'paidAmount'    => (float) $rows->sum('paidAmount'),
        ];
    }

    /** The legacy report's own format, so a printout from either app reads the same. */
    private function dates(?string $start, ?string $end): string
    {
        if (! $start || ! $end) {
            return 'N/A';
        }

        $format = fn (string $date) => CarbonImmutable::parse($date)->format('m/d/Y');

        return $start === $end ? $format($start) : $format($start) . ' - ' . $format($end);
    }

    /** @return list<int> Newest first, always including the current year. */
    private function years(): array
    {
        $first = DB::table('participants')->min('training_start_date');
        $last = DB::table('participants')->max('training_start_date');

        return range(
            max(now()->year, (int) substr((string) $last, 0, 4)),
            min(now()->year, (int) substr((string) ($first ?? now()->toDateString()), 0, 4)),
        );
    }
}
