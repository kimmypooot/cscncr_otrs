<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Services\AttendanceService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** Online participants mark their own attendance: from the code HRD shows in the session to the account's check-in page. */
class CheckInController extends Controller
{
    /** From scanning to checking in: long enough to log in, or to set a first password. */
    private const GRANT_SECONDS = 1800;

    public function __construct(private readonly AttendanceService $attendance) {}

    /** The code to share on screen. The page asks for a new one every minute. */
    public function code(Training $training, QrCodeService $qr): Response
    {
        abort_unless(AttendanceService::online($training), 404);

        $day = AttendanceService::dayOn($training, now());
        $url = $day === null ? null : $this->attendance->checkInUrl($training);

        return Inertia::render('participants/CheckInCode', [
            'heading' => $training->heading(),
            'day'     => $day,
            'url'     => $url,
            'qr'      => $url === null ? null : $qr->buildSvg($url),
        ]);
    }

    /** Where the code leads. Remembered in the session, because the code changes while they log in. */
    public function scan(Request $request, Training $training, int $slot, string $code): Response|RedirectResponse
    {
        if (! $this->attendance->acceptsCheckInCode($training, $slot, $code)) {
            return Inertia::render('public/CheckInExpired', ['training' => $training->name]);
        }

        $request->session()->put('checking_in', ['training' => $training->id, 'until' => now()->getTimestamp() + self::GRANT_SECONDS]);

        return to_route('my-trainings.check-in');
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');
        $training = self::granted($request);

        if ($email === null || $training === null) {
            return to_route('my-trainings.index');
        }

        $day = AttendanceService::dayOn($training, now());

        return Inertia::render('participant/CheckIn', [
            'training' => $training->name,
            'day'      => $day,
            'email'    => $email,
            'people'   => Participant::query()->registeredWith($email)->forTraining($training)->whereIn('status', Participant::HOLDS_SLOT)->get()
                ->map(function (Participant $p) use ($training, $day): array {
                    $mark = AttendanceService::read($day === null ? null : $p->{"day{$day}_status"});

                    return [
                        'id'      => $p->id,
                        'name'    => $p->fullName(),
                        'allowed' => $this->attendance->mayCheckIn($p, $training),
                        'here'    => in_array($mark['status'], AttendanceService::ATTENDED, true),
                        'time'    => $mark['time'],
                    ];
                }),
        ]);
    }

    public function store(Request $request, int $participant): RedirectResponse
    {
        $email = $request->session()->get('participant_email');
        $training = self::granted($request);

        if ($email === null || $training === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'That code has expired. Please scan the one on screen now.']);

            return to_route('my-trainings.index');
        }

        // Per account: thousands check in at once, many from one address.
        if (! RateLimiter::attempt('check-in:' . $email, 30, fn () => true, 300)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Too many attempts. Please try again in a few minutes.']);

            return to_route('my-trainings.check-in');
        }

        $this->attendance->checkIn(Participant::query()->registeredWith($email)->forTraining($training)->findOrFail($participant), $training);

        return to_route('my-trainings.check-in');
    }

    /** The training whose code this browser scanned, until that runs out. */
    public static function granted(Request $request): ?Training
    {
        $grant = $request->session()->get('checking_in');

        return $grant !== null && $grant['until'] >= now()->getTimestamp() ? Training::query()->whereKey($grant['training'])->first() : null;
    }
}
