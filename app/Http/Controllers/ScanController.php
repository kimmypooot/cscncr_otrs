<?php

namespace App\Http\Controllers;

use App\Models\AttendanceScanner;
use App\Services\ScannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The phone's side of the scanner. No login: the link finds the scanner, and
 * its code, typed once, proves the holder was given it.
 */
class ScanController extends Controller
{
    public function __construct(private readonly ScannerService $scanners) {}

    /** Saved on the phone and readable before the code is typed, so it names the training and nobody in it. */
    public function show(string $token): Response
    {
        $scanner = AttendanceScanner::query()->where('token', $token)->first();

        return Inertia::render('scan/Station', [
            'token'       => $token,
            'state'       => $scanner?->state() ?? 'unknown',
            'training'    => $scanner?->training?->name,
            'trainingId'  => $scanner?->training_id,
            'label'       => $scanner?->label,
            'practice'    => (bool) $scanner?->practice,
            'worker'      => parse_url(asset('scanner-sw.js'), PHP_URL_PATH),
            'workerScope' => parse_url(url('scan'), PHP_URL_PATH) . '/',
        ]);
    }

    public function unlock(Request $request, string $token): JsonResponse
    {
        $scanner = $this->scanner($token);
        $grant = $this->scanners->unlock($scanner, $request->validate(['code' => ['required', 'string', 'max:16']])['code']);

        return $grant === null
            ? response()->json(['message' => 'That code is not right. Please check it with the person who set up this scanner.'], 422)
            : response()->json(['grant' => $grant]);
    }

    public function roster(Request $request, string $token): JsonResponse
    {
        return response()->json($this->scanners->roster($this->unlocked($request, $token)))->header('Cache-Control', 'no-store');
    }

    public function sync(Request $request, string $token): JsonResponse
    {
        $scanner = $this->unlocked($request, $token);
        $data = $request->validate([
            'scans'               => ['required', 'array', 'list', 'max:200'],
            'scans.*.id'          => ['required', 'string', 'max:64'],
            'scans.*.participant' => ['required', 'integer'],
            'scans.*.at'          => ['required', 'date'],
        ]);

        return response()->json(['results' => $this->scanners->sync($scanner, $data['scans'])]);
    }

    /** 410 tells the phone this link is over: it deletes its list and keeps what it has not sent. */
    private function scanner(string $token): AttendanceScanner
    {
        $scanner = AttendanceScanner::query()->with(['training', 'creator'])->where('token', $token)->first();
        abort_if($scanner?->state() !== AttendanceScanner::ACTIVE, 410, 'This scanner link no longer works.');

        return $scanner;
    }

    private function unlocked(Request $request, string $token): AttendanceScanner
    {
        $scanner = $this->scanner($token);
        abort_unless($this->scanners->holds($scanner, $request->header('X-Scan-Grant')), 401, 'Please type the code again.');

        return $scanner;
    }
}
