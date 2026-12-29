<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterParticipantRequest;
use App\Mail\RegistrationReceived;
use App\Models\EmailLog;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\RegistrationService;
use App\Services\SlotService;
use App\Services\SupervisoryService;
use App\Support\CalendarEntry;
use App\Support\SupervisoryRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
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
    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly SupervisoryService $supervisory,
        private readonly SlotService $slots,
    ) {}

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

        $email = session('participant_email');
        $mine = $email === null ? null : SlotRequest::query()->where('training_id', $training->id)->where('email', $email)->first();
        // From the email about a held slot, not logged in yet: whose it is shows after that.
        $held = $mine?->isHeld() || ($email === null && request()->boolean('held'));

        if (! $held && $training->registrationClosed()) {
            return Inertia::render('public/RegistrationClosed', [
                'reason' => 'Registration has closed. The closing date for this training has passed. The Human Resource Division can tell you when the next run is scheduled.',
            ])->toResponse(request());
        }

        $values = $email === null ? [] : ParticipantProfile::valuesFor($email);

        if (! $held && ($training->slots <= 0 || SlotRequest::query()->queue($training->id)->exists())) {
            if ($values === []) {
                // Logging in comes back here, to join the waitlist.
                session(['registering_for' => $training->id]);

                return Inertia::render('public/RegistrationClosed', [
                    'reason'   => 'This training is full. You can join the waitlist, or choose another schedule.',
                    'waitlist' => true,
                ])->toResponse(request());
            }

            return Inertia::render('participant/Waitlist', [
                'training' => [
                    'id'    => $training->id,
                    'name'  => $training->name,
                    'start' => $training->start_date?->toDateString(),
                    'end'   => $training->end_date?->toDateString(),
                    'dates' => RegistrationService::formatTrainingDate($training->start_date?->toDateString(), $training->end_date?->toDateString()),
                ],
                'mine'  => $mine?->status === SlotRequest::WAITING ? $mine->id : null,
                'hours' => SlotService::OFFER_HOURS,
            ])->toResponse(request());
        }

        // An account is required. Logging in, or creating one, comes back here.
        if ($values === []) {
            session(['registering_for' => $training->id]);

            return to_route('my-trainings.index');
        }

        return Inertia::render('participant/Register', [
            'training' => [
                'id'                  => $training->id,
                'name'                => $training->name,
                'date_range'          => RegistrationService::formatTrainingDate($training->start_date?->toDateString(), $training->end_date?->toDateString()),
                'start_date'          => $training->start_date?->toDateString(),
                'end_date'            => $training->end_date?->toDateString(),
                'deadline_label'      => $training->deadline?->format('F j, Y'),
                'days_until_deadline' => $training->daysUntilDeadline(),
                'fee_label'           => $training->feeLabel(),
                'mode'                => $training->mode,
                'location'            => $training->location,
                'level'               => $training->level,
                'target'              => $training->target,
                'slots'               => $training->slots,
            ],
            'options' => RegisterParticipantRequest::options(),
            'account' => ['email' => $email, 'values' => $values],
            'heldUntil' => $mine?->isHeld() ? $mine->until() : null,
            'supervisory' => SupervisoryRule::isOn() && $this->supervisory->covers($training)
                ? ['minimum' => SupervisoryRule::minimum(), 'assumed' => SupervisoryRule::assumed()]
                : null,
        ])->toResponse(request());
    }

    public function store(RegisterParticipantRequest $request): RedirectResponse
    {
        $account = session('participant_email');
        $profile = $account === null ? [] : ParticipantProfile::valuesFor($account);

        if ($profile === []) {
            return to_route('registration.create', $request->validated('training_id'));
        }

        // Per account, because an office, or everyone on one mobile network, can share an
        // internet address. The looser limit per address is for one person with many accounts.
        $key = 'register:' . $account;
        $address = 'register-ip:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 10) || RateLimiter::tooManyAttempts($address, 300)) {
            return back()->withErrors([
                'training_id' => 'Too many registration attempts. Try again in a few minutes.',
            ]);
        }

        RateLimiter::hit($key, 600);
        RateLimiter::hit($address, 600);

        // People register themselves only, so the email and name are the account's.
        $data = array_merge(
            $request->validated(),
            array_intersect_key($profile, array_flip(ParticipantProfile::NAMES)),
            ['email' => $account, 'age' => ParticipantProfile::ageFrom($request->validated('birthdate'))],
        );

        try {
            // Together, so a document that could not be saved leaves no registration without it.
            $result = DB::transaction(function () use ($data, $request): array {
                $slot = $this->slots->claim((int) $data['training_id'], $data['email']);
                $result = $this->registrations->register($data, bypassCapacity: $slot !== null);

                if ($result['success']) {
                    $slot?->update(['status' => SlotRequest::REGISTERED]);
                }

                // Only when it was asked for.
                if ($result['success'] && $request->hasFile('supervisory_document')
                    && SupervisoryRule::needsDocument((string) $request->validated('salary_grade'))
                    && $this->supervisory->covers(Training::query()->find($request->integer('training_id')))) {
                    $this->supervisory->attach($result['participant'], $request->file('supervisory_document'));
                }

                return $result;
            });
        } catch (FileException $e) {
            Log::error('[registration] supervisory document not saved', ['error' => $e->getMessage()]);

            return back()->withErrors(['supervisory_document' => 'Your document could not be saved, so you are not registered yet. Please try again.']);
        }

        if (! $result['success']) {
            // A capacity or duplicate refusal is a legitimate outcome, not a
            // validation fault, but it belongs on the form all the same.
            return back()->withErrors(['training_id' => $result['message']])->withInput();
        }

        $participant = $result['participant'];

        ParticipantProfile::store($account, $data);
        AuditLog::record('REGISTRATION_SIGNED', 'participant', $participant->id, detail: "Read and agreed, signed as: {$data['signature']}", actor: 'participant');

        // Delivery failure must never undo a successful registration — the slot
        // is already reserved and the row written. Logged, not surfaced.
        $emailed = true;

        try {
            EmailLog::send($participant->email, new RegistrationReceived($participant), $participant);
        } catch (\Throwable $e) {
            $emailed = false;
            Log::error('[registration] confirmation email failed', [
                'participant_id' => $participant->id,
                'error'          => $e->getMessage(),
            ]);
        }

        $training = Training::query()->find($request->integer('training_id'));

        return to_route('registration.confirmed')
            ->with('registration', [
                'id'       => $participant->id,
                'name'     => $participant->fullName(),
                'training' => $participant->training,
                'dates'    => $participant->date_training,
                'email'    => $participant->email,
                'emailed'  => $emailed,
                'free'     => $training?->feeLabel() === 'Free',
                'googleCalendar' => CalendarEntry::of($participant, $training)?->google(),
            ]);
    }

    /**
     * The confirmation screen.
     *
     * Reads from the flash payload only, so a reload or a shared link shows
     * nothing about anyone — it never looks a participant up by id.
     */
    public function confirmed(): Response|RedirectResponse
    {
        return session('participant_email') === null ? to_route('my-trainings.index') : Inertia::render('participant/RegistrationConfirmed', [
            'registration' => session('registration'),
        ]);
    }
}
