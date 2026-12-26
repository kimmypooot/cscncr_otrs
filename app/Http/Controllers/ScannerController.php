<?php

namespace App\Http\Controllers;

use App\Models\AttendanceScanner;
use App\Models\Training;
use App\Services\AttendanceService;
use App\Services\QrCodeService;
use App\Services\ScannerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Staff's side of the scanner: making the links and turning them off. */
class ScannerController extends Controller
{
    public function __construct(private readonly ScannerService $scanners) {}

    public function index(Request $request, Training $training): Response
    {
        abort_unless(AttendanceService::inPerson($training), 404);

        return Inertia::render('scanners/Index', [
            'heading'  => $training->heading(),
            'scanners' => $this->scanners->visibleTo($request->user())
                ->where('training_id', $training->id)
                ->with(['training', 'creator'])
                ->latest('id')
                ->get()
                ->map(fn (AttendanceScanner $s): array => [
                    'id'       => $s->id,
                    'label'    => $s->label,
                    'practice' => $s->practice,
                    'state'    => $s->state(),
                    'by'       => $s->creator?->displayName(),
                    'expires'  => $s->expires_at->setTimezone('Asia/Manila')->format('F j, Y'),
                    'lastUsed' => $s->last_used_at?->setTimezone('Asia/Manila')->format('F j, g:i A'),
                ]),
        ]);
    }

    public function store(Request $request, Training $training, QrCodeService $qr): RedirectResponse
    {
        $data = $request->validate([
            'label'    => ['nullable', 'string', 'max:60'],
            'practice' => ['required', 'boolean'],
        ]);
        [$scanner, $code] = $this->scanners->issue($training, $request->user(), $data['label'] ?? null, (bool) $data['practice']);
        $url = route('scan.show', $scanner->token);

        Inertia::flash('scanner', ['url' => $url, 'code' => $code, 'practice' => $scanner->practice, 'qr' => $qr->buildSvg($url, logo: false)]);

        return back();
    }

    public function destroy(Request $request, AttendanceScanner $scanner): RedirectResponse
    {
        $this->scanners->turnOff($scanner, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Scanner link turned off.']);

        return back();
    }
}
