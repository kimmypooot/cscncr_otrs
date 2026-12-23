<?php

namespace App\Http\Controllers;

use App\Mail\SignInCode;
use App\Models\Participant;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\CertificateService;
use App\Services\ParticipantService;
use App\Services\SecureStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The participant's account: their registrations, and their proof of payment.
 *
 * The account IS the email address they registered with. A code sent to it
 * proves it is theirs, so there is no password and no accounts table, and this
 * never touches the staff guard. Every query goes through registrations(), so
 * an id belonging to another address is simply not found.
 */
class MyTrainingsController extends Controller
{
    private const CODE_MINUTES = 10;

    /** Trainings the legacy proof of payment page accepts. */
    private const OPEN_CYCLES = [Training::CYCLE_ONGOING_REGISTRATION, Training::CYCLE_ACCEPTING_PAYMENTS];

    public function __construct(private readonly ParticipantService $participants)
    {
    }

    public function index(Request $request): Response
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return Inertia::render('public/ParticipantSignIn', [
                'sentTo' => $request->session()->get('participant_code.email'),
            ]);
        }

        return Inertia::render('public/MyTrainings', [
            'email'         => $email,
            'received'      => $request->session()->get('received'),
            'registrations' => $this->registrations($email)->orderByDesc('id')->get()
                ->map(fn (Participant $p): array => [
                    'id'             => $p->id,
                    'name'           => $p->fullName(),
                    'training'       => $p->training,
                    'dates'          => $p->date_training,
                    'status'         => $p->status,
                    'statusTraining' => $p->status_training,
                    'hasProof'       => (string) $p->proof_file !== '',
                    'canUpload'      => $this->canUpload($p),
                ]),
        ]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        // ascii: the latin1 column cannot be compared with anything wider.
        $email = mb_strtolower($request->validate(
            ['email' => ['required', 'string', 'ascii', 'email', 'max:64']],
            ['email.*' => 'Please enter the email address you registered with.'],
        )['email']);

        $this->limit('participant-code:' . $email, 5, 'email');

        $code = (string) random_int(100000, 999999);
        $request->session()->put('participant_code', [
            'email'   => $email,
            'hash'    => Hash::make($code),
            'expires' => now()->addMinutes(self::CODE_MINUTES)->getTimestamp(),
        ]);

        // After the response, so neither the answer nor its timing tells whether the address is registered.
        defer(function () use ($email, $code): void {
            try {
                if ($this->registrations($email)->exists()) {
                    Mail::to($email)->send(new SignInCode($code, self::CODE_MINUTES));
                }
            } catch (Throwable $e) {
                Log::error('[my-trainings] sign-in code not sent', ['error' => $e->getMessage()]);
            }
        });

        return to_route('my-trainings.index');
    }

    public function signIn(Request $request): RedirectResponse
    {
        $code = $request->validate(
            ['code' => ['required', 'digits:6']],
            ['code.*' => 'Please enter the 6-digit code from the email.'],
        )['code'];
        $pending = $request->session()->get('participant_code');

        if ($pending !== null) {
            // By address, not session: a new session must not buy more guesses.
            $this->limit('participant-guess:' . $pending['email'], 10, 'code');
        }

        if ($pending === null
            || $pending['expires'] < now()->getTimestamp()
            || ! Hash::check($code, $pending['hash'])
            || ! $this->registrations($pending['email'])->exists()) {
            throw ValidationException::withMessages(['code' => 'That code is incorrect or has expired.']);
        }

        $request->session()->regenerate();
        $request->session()->forget('participant_code');
        $request->session()->put('participant_email', $pending['email']);

        return to_route('my-trainings.index');
    }

    /** Signs out, or goes back to entering a different email address. */
    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget(['participant_email', 'participant_code']);
        $request->session()->regenerate();

        return to_route('my-trainings.index');
    }

    public function uploadProof(Request $request, int $participant): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);

        $request->validate([
            'proof_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:3072'],
            'consent'    => ['accepted'],
        ], [
            'proof_file.required'   => 'Please attach your proof of payment.',
            'proof_file.mimes'      => 'Only PDF, JPG, and PNG files are accepted.',
            'proof_file.extensions' => 'Only PDF, JPG, and PNG files are accepted.',
            'proof_file.max'        => 'Maximum allowed file size is 3MB.',
            'proof_file.uploaded'   => 'Maximum allowed file size is 3MB.',
            'consent.accepted'      => 'Please agree to the Data Privacy Notice to proceed.',
        ]);

        if (! $this->canUpload($registration)) {
            throw ValidationException::withMessages(['proof_file' => 'This training is no longer accepting proof of payment.']);
        }

        $this->attach($registration, $request->file('proof_file'));

        return to_route('my-trainings.index')->with('received', $registration->id);
    }

    /** @return Builder<Participant> */
    private function registrations(string $email): Builder
    {
        return Participant::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
    }

    private function canUpload(Participant $participant): bool
    {
        return in_array($participant->status, [Participant::STATUS_PENDING, Participant::STATUS_PROMISSORY_NOTE], true)
            && in_array($this->participants->trainingOf($participant)?->status_trng, self::OPEN_CYCLES, true);
    }

    private function limit(string $key, int $perHour, string $field): void
    {
        if (! RateLimiter::attempt($key, $perHour, fn () => true, 3600)) {
            throw ValidationException::withMessages([$field => 'Too many attempts. Please try again after an hour.']);
        }
    }

    /**
     * The earlier file, if any, stays on disk and in the audit entry, so a
     * wrong replacement can be undone.
     */
    private function attach(Participant $participant, UploadedFile $file): void
    {
        $folder = 'admin/hrd/outputs/'
            . CertificateService::safeSegment((string) $participant->training) . '/'
            . CertificateService::dateFolderFor($participant) . '/'
            . CertificateService::safeSegment($participant->rosterName()) . '/Proof of Payment/';
        $name = $participant->id . '_POP_' . now('Asia/Manila')->format('Ymd_His') . '_' . Str::lower(Str::random(6))
            . '.' . strtolower($file->getClientOriginalExtension());

        $previous = (string) $participant->proof_file;
        $stored = $file->move(SecureStorage::writeTargetForOutput($folder), $name);

        try {
            $participant->forceFill(['proof_file' => $folder . $name])->save();
        } catch (Throwable $e) {
            @unlink($stored->getPathname());

            throw $e;
        }

        AuditLog::record(
            'PROOF_OF_PAYMENT_UPLOADED',
            'participant',
            $participant->id,
            before: ['proof_file' => $previous],
            after: ['proof_file' => $folder . $name],
            detail: ($previous === '' ? 'Uploaded' : 'Replaced') . ' by the participant, for ' . $participant->fullName(),
        );
    }
}
