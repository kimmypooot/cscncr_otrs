<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterParticipantRequest;
use App\Mail\RegistrationReceived;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Public registration for a training programme.
 *
 * No authentication: a participant is a member of the public, not a user of
 * this system. The protections are therefore the framework's CSRF token, a
 * rate limit, closed-vocabulary validation, and a capacity check taken under a
 * row lock in RegistrationService.
 */
class RegistrationController extends Controller
{
    public function __construct(private readonly RegistrationService $registrations)
    {
    }

    /** The form, for one published programme. */
    public function create(Training $training): SymfonyResponse
    {
        // A programme that is not published must not be registrable, and must
        // not confirm its own existence either.
        if ($training->status !== 'Active') {
            return Inertia::render('public/RegistrationClosed', [
                'reason' => 'This training is not open for registration.',
            ])->toResponse(request())->setStatusCode(404);
        }

        return Inertia::render('public/Register', [
            'training' => [
                'id'                  => $training->id,
                'name'                => $training->name,
                'date_range'          => RegistrationService::formatTrainingDate($training->start_date?->toDateString(), $training->end_date?->toDateString()),
                'deadline_label'      => $training->deadline?->format('F j, Y'),
                'days_until_deadline' => $training->daysUntilDeadline(),
                'registration_closed' => $training->registrationClosed(),
                'fee_label'           => $training->feeLabel(),
                'mode'                => $training->mode,
                'location'            => $training->location,
                'level'               => $training->level,
                'target'              => $training->target,
                'slots'               => $training->slots,
            ],
            'options' => RegisterParticipantRequest::options(),
            // Signed in to My Trainings: the form starts filled in.
            'account' => ($email = session('participant_email')) !== null
                ? ['email' => $email, 'values' => ParticipantProfile::valuesFor($email)]
                : null,
        ])->toResponse(request());
    }

    public function store(RegisterParticipantRequest $request): RedirectResponse
    {
        // Keyed on IP: everyone here is anonymous, so there is no session
        // identity to key on. Generous enough for a shared office NAT, which is
        // how most agencies reach this site.
        $key = 'register:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->withErrors([
                'training_id' => 'Too many registration attempts. Try again in a few minutes.',
            ]);
        }

        RateLimiter::hit($key, 600);

        $data = $request->validated();
        $account = session('participant_email');

        if ($account !== null) {
            // Under any other address it would not appear in this account.
            $data['email'] = $account;
        }

        $result = $this->registrations->register($data);

        if (! $result['success']) {
            // A capacity or duplicate refusal is a legitimate outcome, not a
            // validation fault, but it belongs on the form all the same.
            return back()->withErrors(['training_id' => $result['message']])->withInput();
        }

        $participant = $result['participant'];

        if ($account !== null) {
            ParticipantProfile::store($account, $data);
        }

        // Delivery failure must never undo a successful registration — the slot
        // is already reserved and the row written. Logged, not surfaced.
        $emailed = true;

        try {
            Mail::to($participant->email)->send(new RegistrationReceived($participant));
        } catch (\Throwable $e) {
            $emailed = false;
            Log::error('[registration] confirmation email failed', [
                'participant_id' => $participant->id,
                'error'          => $e->getMessage(),
            ]);
        }

        return to_route('registration.confirmed')
            ->with('registration', [
                'name'     => $participant->fullName(),
                'training' => $participant->training,
                'dates'    => $participant->date_training,
                'email'    => $participant->email,
                'emailed'  => $emailed,
            ]);
    }

    /**
     * The confirmation screen.
     *
     * Reads from the flash payload only, so a reload or a shared link shows
     * nothing about anyone — it never looks a participant up by id.
     */
    public function confirmed(): Response
    {
        return Inertia::render('public/RegistrationConfirmed', [
            'registration' => session('registration'),
        ]);
    }
}
