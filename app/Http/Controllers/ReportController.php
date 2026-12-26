<?php

namespace App\Http\Controllers;

use App\Services\PeriodReport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports for a month, quarter or year. HRD only. */
class ReportController extends Controller
{
    public function index(Request $request, PeriodReport $report, CollectionsReportController $collections): Response
    {
        [$period, $year, $number] = $this->chosen($request);

        return Inertia::render('reports/Index', [
            'report'  => $report->build($period, $year, $number),
            'filters' => ['period' => $period, 'year' => $year, 'number' => $number],
            'years'   => $collections->years(),
        ]);
    }

    public function export(Request $request, PeriodReport $report): StreamedResponse
    {
        $data = $report->build(...$this->chosen($request));

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('The download could not be opened.');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as ANSI without it.
            $put = fn (array $line = []) => fputcsv($out, array_map(ParticipantBulkController::cell(...), $line), escape: '');
            $money = fn (float $amount) => number_format($amount, 2, '.', '');

            $put(['CSC NCR training report', $data['title']]);
            $put(['Trainings', $data['trainings']]);
            $put(['Participants', $data['participants']]);
            $put();

            $put(['REVENUE', 'Participants', 'Amount']);
            $put(['Paid', $data['revenue']['paid'], $money($data['revenue']['paidAmount'])]);
            $put(['Pending', $data['revenue']['pending'], $money($data['revenue']['pendingAmount'])]);
            $put(['Promissory Note', $data['revenue']['promissory'], '']);
            $put();

            $put(['PEOPLE TRAINED PER PILLAR', 'Trainings', 'Completions', 'People']);
            foreach ($data['pillars'] as $row) {
                $put(array_values($row));
            }
            $put(['All pillars, each person once', '', '', $data['trained']]);
            $put();

            foreach ($data['breakdown'] as $table) {
                $put([mb_strtoupper($table['title']), 'Participants']);
                foreach ($table['rows'] as $row) {
                    $put(array_values($row));
                }
                $put();
            }

            $codes = array_column($data['offices']['columns'], 'code');
            $put(['PARTICIPANTS BY FIELD OFFICE', 'Date', ...$codes, 'Total']);
            foreach ($data['offices']['rows'] as $row) {
                $put([$row['training'], $row['dates'], ...array_map(fn (string $code): int => $row['counts'][$code] ?? 0, $codes), $row['total']]);
            }
            $put(['TOTAL', '', ...array_map(fn (string $code): int => $data['offices']['totals'][$code], $codes), $data['participants']]);
            fclose($out);
        }, 'training-report-' . Str::slug($data['title']) . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{'month'|'quarter'|'year', int, int} Anything that makes no sense becomes the current quarter. */
    private function chosen(Request $request): array
    {
        $now = now('Asia/Manila');
        $period = $request->string('period')->toString();
        $period = in_array($period, ['month', 'quarter', 'year'], true) ? $period : 'quarter';
        $year = $request->integer('year');
        $number = $request->integer('number');
        $last = $period === 'month' ? 12 : 4;

        return [
            $period,
            $year >= 2000 && $year <= 2100 ? $year : $now->year,
            $number >= 1 && $number <= $last ? $number : ($period === 'month' ? $now->month : $now->quarter),
        ];
    }
}
