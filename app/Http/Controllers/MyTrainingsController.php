<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterParticipantRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Mail\SignInCode;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Services\AttendanceService;
use App\Services\AuditLog;
use App\Services\CertificateService;
use App\Services\ParticipantService;
use App\Services\QrCodeService;
use App\Services\RegistrationService;
use App\Services\SecureStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * The participant's account: their registrations, payment, attendance QR code,
 * certificates and profile.
 *
 * The account IS the email address. A code sent to it proves it is theirs, so
 * there is no password, and this never touches the staff guard. An address with
 * no registration yet fills in its profile first, which creates the account. Every query goes through registrations(), so
 * an id belonging to another address is simply not found.
 */
class MyTrainingsController extends Controller
{
    /** Address => page. */
    public const SECTIONS = [
        'trainings'    => 'participant/Trainings',
        'qr-code'      => 'participant/QrCode',
        'certificates' => 'participant/Certificates',
    ];

    private const CODE_MINUTES = 10;

    /** Trainings the legacy proof of payment page accepts. */
    private const OPEN_CYCLES = [Training::CYCLE_ONGOING_REGISTRATION, Training::CYCLE_ACCEPTING_PAYMENTS];

    public function __construct(
        private readonly ParticipantService $participants,
        private readonly AttendanceService $attendance,
    ) {
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return $this->entry($request, creating: false);
        }

        if (ParticipantProfile::valuesFor($email) === []) {
            return to_route('my-trainings.profile');
        }

        return Inertia::render('participant/Dashboard', [
            'registrations' => $this->presented($email),
            'offered'       => Training::query()->published()->orderBy('start_date')->get()
                ->reject(fn (Training $t) => $t->registrationClosed() || $t->slots <= 0)
                ->take(5)
                ->map(fn (Training $t) => [
                    'id'       => $t->id,
                    'name'     => $t->name,
                    'dates'    => RegistrationService::formatTrainingDate($t->start_date?->toDateString(), $t->end_date?->toDateString()),
                    'deadline' => $t->deadline?->format('F j, Y'),
                ])->values(),
        ]);
    }

    /** Create an account: the same emailed code, then the details. */
    public function register(Request $request): Response|RedirectResponse
    {
        return $request->session()->has('participant_email')
            ? to_route('my-trainings.index')
            : $this->entry($request, creating: true);
    }

    private function entry(Request $request, bool $creating): Response
    {
        return Inertia::render('public/ParticipantSignIn', [
            'creating'       => $creating,
            'sentTo'         => $request->session()->get('participant_code.email'),
            'registeringFor' => Training::query()->published()
                ->whereKey($request->session()->get('registering_for'))->value('name'),
        ]);
    }

    /** My Trainings, My QR Code and Certificates: the same registrations, each showing its part. */
    public function section(Request $request, string $section): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null || ParticipantProfile::valuesFor($email) === []) {
            return to_route('my-trainings.index');
        }

        return Inertia::render(self::SECTIONS[$section], [
            'registrations' => $this->presented($email),
            'received'      => $request->session()->get('received'),
            'upload'        => $request->integer('upload') ?: null,
        ]);
    }

    /** @return Collection<int,array<string,mixed>> */
    private function presented(string $email): Collection
    {
        return $this->registrations($email)->orderByDesc('id')->get()->map($this->present(...))->toBase();
    }

    public function sendCode(Request $request): RedirectResponse
    {
        // ascii: the latin1 column cannot be compared with anything wider.
        $email = mb_strtolower($request->validate(
            ['email' => ['required', 'string', 'ascii', 'email', 'max:64']],
            ['email.*' => 'Please enter a valid email address.'],
        )['email']);

        $this->limit('participant-code:' . $email, 5, 'email');
        $this->limit('participant-code-ip:' . $request->ip(), 40, 'email');

        $code = (string) random_int(100000, 999999);
        $request->session()->put('participant_code', [
            'email'   => $email,
            'hash'    => Hash::make($code),
            'expires' => now()->addMinutes(self::CODE_MINUTES)->getTimestamp(),
        ]);

        // After the response, so a slow mail server does not hold up the page.
        defer(function () use ($email, $code): void {
            try {
                // Anyone can type in any address, and the mailbox has a daily sending limit
                // that registration emails share, so unknown addresses get a capped part of it.
                // shortcut: 200 a day for the whole site, raise it if the log line below appears on a normal day.
                if (ParticipantProfile::valuesFor($email) === []
                    && ! RateLimiter::attempt('participant-code-new', 200, fn () => true, 86400)) {
                    Log::warning('[my-trainings] daily limit of codes for new addresses reached');

                    return;
                }

                Mail::to($email)->send(new SignInCode($code, self::CODE_MINUTES));
            } catch (Throwable $e) {
                Log::error('[my-trainings] sign-in code not sent', ['error' => $e->getMessage()]);
            }
        });

        return to_route($request->boolean('creating') ? 'my-trainings.register' : 'my-trainings.index');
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
            || ! Hash::check($code, $pending['hash'])) {
            throw ValidationException::withMessages(['code' => 'That code is incorrect or has expired.']);
        }

        $request->session()->regenerate();
        $request->session()->forget('participant_code');
        $request->session()->put('participant_email', $pending['email']);

        return ParticipantProfile::valuesFor($pending['email']) === []
            ? to_route('my-trainings.profile')
            : $this->onward($request);
    }

    /** Back to the training they were registering for, if any. */
    private function onward(Request $request): RedirectResponse
    {
        $training = $request->session()->pull('registering_for');

        return $training === null ? to_route('my-trainings.index') : to_route('registration.create', $training);
    }

    /** Signs out, or goes back to entering a different email address. */
    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget(['participant_email', 'participant_code', 'registering_for']);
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

        return to_route('my-trainings.section', 'trainings')->with('received', $registration->id);
    }

    public function profile(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $values = ParticipantProfile::valuesFor($email);

        return Inertia::render('participant/Profile', [
            'email'        => $email,
            'values'       => $values,
            'options'      => RegisterParticipantRequest::options(),
            'newAccount'   => $values === [],
            'nameEditable' => ! $this->registrations($email)->exists(),
            'saved'        => (bool) $request->session()->get('saved'),
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $data = $request->validated();
        $created = ParticipantProfile::valuesFor($email) === [];
        ParticipantProfile::store($email, $data);

        if ($created) {
            AuditLog::record(
                'PARTICIPANT_ACCOUNT_CREATED',
                'participant_profile',
                ParticipantProfile::query()->where('email', $email)->value('id'),
                detail: "{$data['lname']}, {$data['fname']} agreed to the Privacy Policy",
            );

            return $this->onward($request);
        }

        // Trainings not finished yet get the new details; past records stay as they
        // were. Not the office: that decides which field office handles the record.
        // Same name only, because some addresses registered several people.
        $changes = array_diff_key($data, ['location' => 0]);
        $me = $this->registrations($email)->latest('id')->first();
        $current = $this->registrations($email)
            ->where('fname', $me?->fname)
            ->where('lname', $me?->lname)
            ->whereDate('training_end_date', '>=', now('Asia/Manila')->toDateString())
            ->get();

        foreach ($current as $registration) {
            $before = $registration->only(array_keys($changes));
            $registration->forceFill($changes)->save();
            AuditLog::recordChange(
                'PARTICIPANT_UPDATED',
                'participant',
                $registration->id,
                $before,
                $registration->only(array_keys($changes)),
                'Updated by the participant: ' . $registration->fullName(),
            );
        }

        return to_route('my-trainings.profile')->with('saved', true);
    }

    /** The participant's own proof of payment, certificate or QR code. */
    public function file(Request $request, int $participant, string $file, QrCodeService $qr): SymfonyResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);

        if ($file === 'qr') {
            abort_unless($this->attendance->applies($registration, $this->participants->trainingOf($registration)), 404);
            $response = response($qr->buildSvg($this->attendance->url($registration), logo: false), 200, ['Content-Type' => 'image/svg+xml']);
        } else {
            $path = $file === 'proof'
                ? SecureStorage::resolveOutputPath($registration->proof_file)
                : SecureStorage::resolveCertificatePath($registration->cert_file);
            abort_if($path === null, 404, 'That file is no longer available.');
            $response = response()->file($path, [
                'Content-Type'           => SecureStorage::mimeTypeFor($path),
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // file() marks its response public, and this site sits behind a CDN.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** @return array<string,mixed> */
    private function present(Participant $p): array
    {
        $training = $this->participants->trainingOf($p);
        $inPerson = $this->attendance->applies($p, $training);

        return [
            'id'             => $p->id,
            'name'           => $p->fullName(),
            'training'       => $p->training,
            'dates'          => $p->date_training,
            'upcoming'       => ($p->training_end_date?->toDateString() ?? '') >= now('Asia/Manila')->toDateString(),
            'mode'           => $training?->mode,
            'venue'          => $training?->location,
            'fee'            => $training?->feeLabel(),
            'status'         => $p->status,
            'orno'           => $p->orno,
            'ordate'         => $p->ordate,
            'statusTraining' => $p->status_training,
            'hasProof'       => (string) $p->proof_file !== '',
            'canUpload'      => $this->canUpload($p),
            'hasCertificate' => SecureStorage::resolveCertificatePath($p->cert_file) !== null,
            'attendance'     => $inPerson ? $this->attendance->days($p, $training) : null,
        ];
    }

    /** @return Builder<Participant> */
    private function registrations(string $email): Builder
    {
        return Participant::query()->registeredWith($email);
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
