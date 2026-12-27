<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddParticipantRequest;
use App\Http\Requests\RegisterParticipantRequest;
use App\Mail\ParticipantUpdate;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** HRD registering someone by hand. HRD only, by route: it ignores the registration deadline. */
class AddParticipantController extends Controller
{
    public function create(Training $training): Response
    {
        return Inertia::render('participants/Create', [
            'training' => [
                'id'        => $training->id,
                'name'      => $training->name,
                'dateRange' => $training->dateRange(),
                'slots'     => $training->slots,
            ],
            'options' => RegisterParticipantRequest::options(),
        ]);
    }

    public function store(AddParticipantRequest $request, RegistrationService $registrations): RedirectResponse
    {
        $result = $registrations->register($request->validated(), staff: $request->user());

        if (! $result['success']) {
            return back()->withErrors(['training_id' => $result['message']]);
        }

        $participant = $result['participant'];

        AuditLog::record(
            'PARTICIPANT_ADDED',
            'participant',
            $participant->id,
            after: ['training' => $participant->training, 'location' => $participant->location],
            detail: 'Added by staff: ' . $participant->fullName() . ' to ' . $participant->training,
        );

        ParticipantUpdate::sendLater($participant, ParticipantUpdate::ADDED);

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $participant->fullName() . ' has been successfully registered.',
        ]);

        return to_route('participants.index', $request->route('training'));
    }
}
