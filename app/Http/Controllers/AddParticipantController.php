<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddParticipantRequest;
use App\Http\Requests\RegisterParticipantRequest;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\RegistrationService;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Staff registering someone by hand, for HRD and the field offices. */
class AddParticipantController extends Controller
{
    public function create(Request $request, Training $training): Response
    {
        $user = $request->user();

        return Inertia::render('participants/Create', [
            'training' => [
                'id'        => $training->id,
                'name'      => $training->name,
                'dateRange' => $training->dateRange(),
                'slots'     => $training->slots,
            ],
            'options'      => RegisterParticipantRequest::options(),
            // A field office adds to itself only; HRD chooses.
            'lockedOffice' => $user->isHrdAdmin() ? null : [
                'code'  => AddParticipantRequest::locationFor($user->type),
                'label' => Office::label($user->type),
            ],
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

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $participant->fullName() . ' has been successfully registered.',
        ]);

        return to_route('participants.index', $request->route('training'));
    }
}
