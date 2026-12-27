<?php

namespace App\Http\Controllers;

use App\Services\DemandReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What people want to attend, to help plan the next schedule. HRD only. */
class DemandReportController extends Controller
{
    public function index(Request $request, DemandReport $report, CollectionsReportController $collections): Response
    {
        return Inertia::render('reports/Demand', [
            'report' => $report->build($this->year($request)),
            'years'  => $collections->years(),
        ]);
    }

    public function export(Request $request, DemandReport $report): StreamedResponse
    {
        $data = $report->build($this->year($request));

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('The download could not be opened.');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as ANSI without it.
            $put = fn (array $line = []) => fputcsv($out, array_map(ParticipantBulkController::cell(...), $line), escape: '');

            $put(['CSC NCR training demand', $data['year']]);
            $put();
            $put(['TRAINING', 'Runs', 'Registered', 'Cancelled', 'Slots offered', 'Filled (%)', 'Joined the waitlist', 'Did not get a slot', 'High demand']);
            foreach ($data['trainings'] as $row) {
                $put([$row['training'], $row['runs'], $row['registered'], $row['cancelled'], $row['offered'], $row['filled'], $row['waited'], $row['missed'], $row['high'] ? 'Yes' : '']);
            }
            $put();
            $put(['TRAININGS AGENCIES ASKED FOR', 'Requests', 'People', 'Agencies']);
            foreach ($data['asked'] as $row) {
                $put([$row['title'], $row['requests'], $row['people'], $row['agencies']]);
            }
            fclose($out);
        }, "training-demand-{$data['year']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 2000 && $year <= 2100 ? $year : now('Asia/Manila')->year;
    }
}
