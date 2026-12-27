<?php

namespace App\Http\Controllers;

use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Training;
use App\Services\SlotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Waiting for a slot in a full training: the participant's side, then HRD's page. */
class WaitlistController extends Controller
{
    public function __construct(private readonly SlotService $slots) {}

    public function join(Request $request, Training $training): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null || ParticipantProfile::valuesFor($email) === []) {
            return to_route('registration.create', $training);
        }

        $this->slots->join($training, $email);

        return to_route('registration.create', $training);
    }

    public function leave(Request $request, int $slotRequest): RedirectResponse
    {
        $mine = SlotRequest::query()->where('email', $request->session()->get('participant_email') ?? '')->findOrFail($slotRequest);
        $this->slots->leave($mine);

        Inertia::flash('toast', ['type' => 'success', 'message' => $mine->status === SlotRequest::OFFERED
            ? 'You gave up the slot. Thank you for letting us know.'
            : 'You are off the waitlist.']);

        return to_route('my-trainings.index');
    }

    public function index(): Response
    {
        SlotService::moveLater();

        $trainings = SlotRequest::query()->open()->with('training')->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [SlotRequest::OFFERED])
            ->orderBy('queued_at')->orderBy('id')->get()
            ->filter(fn (SlotRequest $r): bool => $r->training !== null)
            ->groupBy('training_id')
            ->sortBy(fn ($group) => $group[0]->training->start_date?->toDateString() ?? '9999')
            ->map(fn ($group): array => [
                'id'     => $group[0]->training_id,
                'name'   => $group[0]->training->name,
                'dates'  => $group[0]->training->dateRange(),
                'slots'  => $group[0]->training->slots,
                'closed' => ! $group[0]->training->isPublished() || $group[0]->training->registrationClosed(),
                'people' => $group->map(fn (SlotRequest $r): array => [
                    'id'     => $r->id,
                    'name'   => $r->name,
                    'email'  => $r->email,
                    'held'   => $r->status === SlotRequest::OFFERED,
                    'since'  => $r->queued_at?->setTimezone('Asia/Manila')->format('F j, Y, g:i A'),
                    'until'  => $r->until(),
                    'by'     => $r->invited_by === null ? null : implode(', ', array_filter([$r->inviter_name, $r->inviter_agency])),
                ])->values(),
            ])->values();

        return Inertia::render('waitlist/Index', ['trainings' => $trainings]);
    }

    public function destroy(Request $request, SlotRequest $slotRequest): RedirectResponse
    {
        $this->slots->leave($slotRequest, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $slotRequest->name . ' was removed.']);

        return back();
    }
}
