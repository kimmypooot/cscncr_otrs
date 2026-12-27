<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Services\AttendanceService;
use App\Services\ParticipantService;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Where a participant's QR code leads: staff see who it is and mark them present. */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly ParticipantService $participants,
    ) {}

    public function show(Request $request, Participant $participant, string $code): Response
    {
        abort_unless(hash_equals($this->attendance->code($participant), $code), 404);
        $this->participants->assertCanManage($request->user(), $participant);

        $training = $this->participants->trainingOf($participant);
        abort_unless($this->attendance->applies($participant, $training), 404);

        return Inertia::render('participants/Attendance', [
            'person'  => $participant->fullName(),
            'entries' => [$this->present($participant)],
        ]);
    }

    /** The participant's permanent QR code: whatever they have today. */
    public function scan(Request $request, ParticipantProfile $profile, string $code): Response
    {
        abort_unless(hash_equals($this->attendance->code($profile), $code), 404);

        return Inertia::render('participants/Attendance', [
            'person'  => Participant::query()->registeredWith($profile->email)->visibleTo($request->user())->latest('id')->first()?->fullName(),
            'entries' => $this->attendance->today($profile, $request->user())->map($this->present(...)),
        ]);
    }

    /** @return array<string,mixed> */
    private function present(Participant $participant): array
    {
        $training = $this->participants->trainingOf($participant);

        return [
            'id'          => $participant->id,
            'code'        => $this->attendance->code($participant),
            'name'        => $participant->fullName(),
            'agency'      => $participant->agency_name,
            'officeLabel' => Office::label($participant->location),
            'status'      => $training?->statusLabel($participant->status) ?? $participant->status,
            'training'    => $participant->training,
            'days'        => $this->attendance->days($participant, $training),
        ];
    }

    public function store(Request $request, Participant $participant, string $code): RedirectResponse
    {
        abort_unless(hash_equals($this->attendance->code($participant), $code), 404);

        $this->attendance->mark(
            $participant,
            (bool) $request->validate(['present' => ['required', 'boolean']])['present'],
            $request->user(),
        );

        return back();
    }
}
