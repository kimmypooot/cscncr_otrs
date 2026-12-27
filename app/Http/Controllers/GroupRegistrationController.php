<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReserveGroupRequest;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Training;
use App\Services\RegistrationService;
use App\Services\SlotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Somebody with an account reserving slots for others in their agency. Each person then registers themselves. */
class GroupRegistrationController extends Controller
{
    public function __construct(private readonly SlotService $slots) {}

    public function create(Request $request, Training $training): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null || ($profile = ParticipantProfile::valuesFor($email)) === []) {
            return to_route('my-trainings.index');
        }

        abort_unless($training->isPublished(), 404);

        return Inertia::render('participant/Group', [
            'training' => [
                'id'    => $training->id,
                'name'  => $training->name,
                'start' => $training->start_date?->toDateString(),
                'end'   => $training->end_date?->toDateString(),
                'dates' => RegistrationService::formatTrainingDate($training->start_date?->toDateString(), $training->end_date?->toDateString()),
            ],
            'agency' => $profile['agency_name'] ?? '',
            'free'   => $this->slots->freeFor($training),
            'limit'  => SlotService::GROUP_LIMIT,
            'days'   => SlotService::GROUP_DAYS,
            'people' => SlotRequest::query()->where('training_id', $training->id)->where('invited_by', $email)->orderBy('id')->get()
                ->map(fn (SlotRequest $r): array => [
                    'id'     => $r->id,
                    'name'   => $r->name,
                    'email'  => $r->email,
                    // One whose time ran out reads as ended, though nobody has looked since.
                    'status' => $r->status === SlotRequest::OFFERED && ! $r->isHeld() ? SlotRequest::ENDED : $r->status,
                    'until'  => $r->until(),
                ]),
        ]);
    }

    public function store(ReserveGroupRequest $request, Training $training): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null || ParticipantProfile::valuesFor($email) === []) {
            return to_route('my-trainings.index');
        }

        $count = $this->slots->reserve($training, $email, $request->validated('people'));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} " . ($count === 1 ? 'slot is' : 'slots are') . ' reserved. We are emailing each person.']);

        return to_route('my-trainings.group.create', $training);
    }

    public function destroy(Request $request, int $slotRequest): RedirectResponse
    {
        $theirs = SlotRequest::query()->where('invited_by', $request->session()->get('participant_email') ?? '')->findOrFail($slotRequest);
        $this->slots->leave($theirs);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The slot of ' . $theirs->name . ' was released.']);

        return to_route('my-trainings.group.create', $theirs->training_id);
    }
}
