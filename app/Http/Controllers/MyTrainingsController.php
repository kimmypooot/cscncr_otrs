<?php

namespace App\Http\Controllers;

use App\Enums\MailedReceiptStatus;
use App\Http\Requests\RegisterParticipantRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Mail\SignInCode;
use App\Models\EmailLog;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Training;
use App\Rules\OutputFile;
use App\Rules\ParticipantPasswordPolicy;
use App\Services\AttendanceService;
use App\Services\AuditLog;
use App\Services\CertificateService;
use App\Services\EvaluationService;
use App\Services\MailedReceiptService;
use App\Services\ParticipantService;
use App\Services\QrCodeService;
use App\Services\RefundService;
use App\Services\SecureStorage;
use App\Services\TrainingOutputService;
use App\Services\WithdrawalService;
use App\Support\CalendarEntry;
use App\Support\CourierSettings;
use App\Support\Office;
use App\Support\ProofOfPaymentPdf;
use App\Support\RegistrationState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * The participant's account: their registrations, payment, attendance QR code,
 * certificates and profile.
 *
 * The account IS the email address. A code sent to it proves it is theirs and
 * lets them set a password, for a first login and a forgotten one alike; this
 * never touches the staff guard. An address with no registration yet then fills
 * in its profile, which creates the account. Every query goes through registrations(), so
 * an id belonging to another address is simply not found.
 */
class MyTrainingsController extends Controller
{
    /** Address => page. */
    public const SECTIONS = [
        'certificates' => 'participant/Certificates',
        'account'      => 'participant/Account',
    ];

    private const CODE_MINUTES = 10;

    /** Trainings the legacy proof of payment page accepts. */
    private const OPEN_CYCLES = [Training::CYCLE_ONGOING_REGISTRATION, Training::CYCLE_ACCEPTING_PAYMENTS];

    public function __construct(
        private readonly ParticipantService $participants,
        private readonly AttendanceService $attendance,
        private readonly CertificateService $certificates,
        private readonly TrainingOutputService $outputs,
        private readonly EvaluationService $evaluations,
        private readonly RefundService $refunds,
        private readonly MailedReceiptService $mailedReceipts,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            // Emails and other pages lead here. Keeps a message meant for the login page.
            $request->session()->reflash();

            return to_route('my-trainings.login');
        }

        if (ParticipantProfile::needsPassword($email)) {
            return to_route('my-trainings.password');
        }

        if (ParticipantProfile::valuesFor($email) === []) {
            return to_route('my-trainings.profile');
        }

        $registrations = $this->presented($email);

        return Inertia::render('participant/Trainings', [
            'registrations' => $registrations,
            'next'          => RegistrationState::next($registrations),
            'received'      => $request->session()->get('received'),
            'upload'        => $request->integer('upload') ?: null,
            // Null hides asking for a mailed receipt.
            'courier'       => CourierSettings::open(),
            'slots'         => SlotRequest::query()->open()->where('email', $email)->with('training')->orderBy('queued_at')->get()
                ->filter(fn (SlotRequest $r): bool => $r->training !== null && ($r->status === SlotRequest::WAITING || $r->isHeld()))
                ->map(fn (SlotRequest $r): array => [
                    'id'       => $r->id,
                    'training' => $r->training_id,
                    'name'     => $r->training->name,
                    'dates'    => $r->training->dateRange(),
                    'until'    => $r->isHeld() ? $r->until() : null,
                    'by'       => $r->invited_by === null ? null : $r->inviter_name,
                ])->values(),
        ]);
    }

    public function loginPage(Request $request): Response|RedirectResponse
    {
        return $this->entry($request, 'login');
    }

    public function register(Request $request): Response|RedirectResponse
    {
        return $this->entry($request, 'register');
    }

    /** Also how someone who registered before accounts existed sets a first password. */
    public function forgot(Request $request): Response|RedirectResponse
    {
        return $this->entry($request, 'forgot');
    }

    private function entry(Request $request, string $mode): Response|RedirectResponse
    {
        if ($request->session()->has('participant_email')) {
            return to_route('my-trainings.index');
        }

        Inertia::clearHistory();

        return Inertia::render('auth/ParticipantLogin', [
            'mode'           => $mode,
            'sentTo'         => $request->session()->get('participant_code.email'),
            'google'         => filled(config('services.google.client_id')),
            'registeringFor' => Training::query()->published()
                ->whereKey($request->session()->get('registering_for'))->value('name'),
        ]);
    }

    /** Certificates and My Account. */
    public function section(Request $request, string $section): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null || ParticipantProfile::needsPassword($email) || ParticipantProfile::valuesFor($email) === []) {
            return to_route('my-trainings.index');
        }

        return Inertia::render(self::SECTIONS[$section], $section === 'account'
            ? ['values' => $this->accountValues($email)]
            : ['registrations' => $this->presented($email)]);
    }

    /** @return array<string,?string> Only what the page shows: the home address and the like stay here. */
    private function accountValues(string $email): array
    {
        $values = ParticipantProfile::valuesFor($email);

        return [
            'mobileno'      => $values['mobileno'] ?? null,
            'agency_name'   => $values['agency_name'] ?? null,
            'positiontitle' => $values['positiontitle'] ?? null,
            'office'        => isset($values['location']) ? Office::label($values['location']) : null,
        ];
    }

    /** The permanent QR code of the account, the same for every training. */
    public function qr(Request $request, QrCodeService $qr): SymfonyResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $profile = ParticipantProfile::query()->where('email', $email)->firstOrFail();

        return response($qr->buildSvg($this->attendance->accountUrl($profile)), 200, [
            'Content-Type'  => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return Collection<int,array<string,mixed>> */
    private function presented(string $email): Collection
    {
        return $this->registrations($email)->with(['certificates', 'outputs', 'evaluations.ratings', 'refunds.steps', 'mailedReceipts.steps'])->orderByDesc('id')->get()->map($this->present(...))->toBase();
    }

    public function sendCode(Request $request): RedirectResponse
    {
        // ascii: the latin1 column cannot be compared with anything wider.
        $email = mb_strtolower($request->validate(
            ['email' => ['required', 'string', 'ascii', 'email', 'max:64']],
            ['email.*' => 'Please enter a valid email address.'],
        )['email']);

        $this->limit('participant-code:' . $email, 5, 'email');
        $this->limit('participant-code-ip:' . $request->ip(), 100, 'email');

        // Decided by the office: say so, rather than send a code, even though it tells whoever
        // typed the address that it has registered. The limits above slow down guessing.
        if ($request->input('mode') === 'register') {
            if (ParticipantProfile::passwordHash($email) !== null) {
                throw ValidationException::withMessages(['has_password' => 'You already have an account. Please log in.']);
            }

            if (ParticipantProfile::valuesFor($email) !== []) {
                throw ValidationException::withMessages(['has_registration' => 'You already have an account. Please set your password.']);
            }
        }

        // Anyone can type in any address, and the mailbox has a daily sending limit
        // that registration emails share, so unknown addresses get a capped part of it.
        $send = ParticipantProfile::valuesFor($email) !== []
            || RateLimiter::attempt('participant-code-new', (int) config('otrs.new_codes_per_day'), fn () => true, 86400);

        if (! $send) {
            Log::warning('[my-trainings] daily limit of codes for new addresses reached');

            // Only here: on the password page it would tell that the address has not registered.
            if ($request->input('mode') === 'register') {
                throw ValidationException::withMessages(['email' => 'We cannot send any more codes to new accounts today. Please try again tomorrow.']);
            }
        }

        $code = (string) random_int(100000, 999999);
        $request->session()->put('participant_code', [
            'email'   => $email,
            'hash'    => Hash::make($code),
            'expires' => now()->addMinutes(self::CODE_MINUTES)->getTimestamp(),
        ]);

        // After the response, so a slow mail server does not hold up the page.
        defer(function () use ($email, $code, $send): void {
            if (! $send) {
                return;
            }

            try {
                EmailLog::send($email, new SignInCode($code, self::CODE_MINUTES));
            } catch (Throwable $e) {
                Log::error('[my-trainings] sign-in code not sent', ['error' => $e->getMessage()]);
            }
        });

        return to_route($request->input('mode') === 'register' ? 'my-trainings.register' : 'my-trainings.forgot');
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

        $this->enter($request, $pending['email']);
        // The code stands in for the current password, once.
        $request->session()->put('participant_reset', true);

        return to_route('my-trainings.password');
    }

    public function google(): SymfonyResponse
    {
        abort_if(blank(config('services.google.client_id')), 404);

        return Socialite::driver('google')->redirect();
    }

    /** Google has proved the address is theirs, so no code is emailed and no password is needed. */
    public function googleCallback(Request $request): RedirectResponse
    {
        abort_if(blank(config('services.google.client_id')), 404);

        try {
            $user = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            // Also someone pressing Cancel, so not an error.
            Log::info('[my-trainings] Google sign-in not completed', ['error' => $e->getMessage()]);

            return to_route('my-trainings.login')->withErrors(['google' => 'Google sign-in did not finish. Please try again.']);
        }

        $email = mb_strtolower((string) $user->getEmail());

        // The same limits as a typed address.
        if (($user->user['email_verified'] ?? false) !== true
            || validator(['email' => $email], ['email' => ['required', 'ascii', 'email', 'max:64']])->fails()) {
            return to_route('my-trainings.login')->withErrors(['google' => 'We cannot use that Google account. Please continue with your email address instead.']);
        }

        $this->enter($request, $email);
        $request->session()->put('participant_google', true);

        return $this->onward($request);
    }

    public function logIn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'string', 'ascii', 'email', 'max:64'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'email.*'    => 'Please enter a valid email address.',
            'password.*' => 'Please enter your password.',
        ]);
        $email = mb_strtolower($data['email']);

        // Per address and email first, so a stranger's guesses rarely lock the owner out.
        $this->limit('participant-login:' . $email . '|' . $request->ip(), 10, 'email');
        $this->limit('participant-login:' . $email, 50, 'email');

        $hash = ParticipantProfile::passwordHash($email);

        // Hashing anyway when there is no account keeps the timing from telling.
        if ($hash === null) {
            Hash::make($data['password']);
        }

        $correct = $hash !== null && Hash::check($data['password'], $hash);

        if (! $correct) {
            throw ValidationException::withMessages([
                'email' => 'The email address or password is incorrect. If you have not set a password yet, please select "Set or reset your password" below.',
            ]);
        }

        RateLimiter::clear('participant-login:' . $email . '|' . $request->ip());
        $this->enter($request, $email);

        return $this->onward($request);
    }

    public function password(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        return $email === null ? to_route('my-trainings.index') : Inertia::render('participant/Password', [
            'email'        => $email,
            'needsCurrent' => $this->needsCurrentPassword($request, $email),
            'newAccount'   => ParticipantProfile::valuesFor($email) === [],
            'saved'        => (bool) $request->session()->get('saved'),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $needsCurrent = $this->needsCurrentPassword($request, $email);
        $data = $request->validate([
            'current_password' => $needsCurrent ? ['required', 'string', 'max:255'] : ['nullable'],
            // max: bcrypt ignores, or refuses, anything past 72 bytes.
            'password' => ['required', 'string', 'ascii', 'max:72', 'confirmed', new ParticipantPasswordPolicy(Str::before($email, '@'))],
        ], [
            'password.ascii'     => 'Please use only letters without accents, numbers, spaces and symbols.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        if ($needsCurrent) {
            $this->limit('participant-login:' . $email . '|' . $request->ip(), 10, 'current_password');

            if (! Hash::check($data['current_password'], (string) ParticipantProfile::passwordHash($email))) {
                throw ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
            }
        }

        ParticipantProfile::setPassword($email, $data['password']);
        $this->enter($request, $email);
        AuditLog::record(
            'PARTICIPANT_PASSWORD_SET',
            'participant_profile',
            ParticipantProfile::query()->where('email', $email)->value('id'),
            detail: $needsCurrent ? 'Changed by the participant' : 'Set by the participant after an emailed code',
        );

        return $needsCurrent ? to_route('my-trainings.password')->with('saved', true) : $this->onward($request);
    }

    private function needsCurrentPassword(Request $request, string $email): bool
    {
        return ! $request->session()->has('participant_reset') && ParticipantProfile::passwordHash($email) !== null;
    }

    private function enter(Request $request, string $email): void
    {
        $request->session()->regenerate();
        $request->session()->forget(['participant_code', 'participant_reset', 'participant_google']);
        $request->session()->put(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    /** To the details when there are none yet, else back to the training they were registering for, if any. */
    private function onward(Request $request): RedirectResponse
    {
        if (ParticipantProfile::valuesFor($request->session()->get('participant_email')) === []) {
            return to_route('my-trainings.profile');
        }

        // They scanned the code of an online session. It stays in the session: the check-in itself needs it.
        if (CheckInController::granted($request) !== null) {
            return to_route('my-trainings.check-in');
        }

        // They came from the code on the wall, and the session is ending now.
        if ($evaluating = $request->session()->pull('evaluating')) {
            return to_route('evaluate', $evaluating);
        }

        $training = $request->session()->pull('registering_for');

        return $training === null ? to_route('my-trainings.index') : to_route('registration.create', $training);
    }

    /** Signs out, or goes back to entering a different email address. */
    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget(['participant_email', 'participant_key', 'participant_reset', 'participant_google', 'participant_code', 'registering_for', 'evaluating', 'checking_in']);
        $request->session()->regenerate();

        return to_route('my-trainings.login');
    }

    /** The bell was opened. Up to the newest one it showed, so one that came since stays new. */
    public function readNotifications(Request $request): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        ParticipantNotification::query()
            ->ofAccount($email)
            ->whereNull('read_at')
            ->where('id', '<=', $request->validate(['upto' => ['required', 'integer']])['upto'])
            ->update(['read_at' => now()]);

        return back(fallback: route('my-trainings.index'));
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

    public function uploadOutput(Request $request, int $participant, int $day): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);

        $request->validate(['file' => ['bail', 'required', 'file', 'max:10240', new OutputFile]], [
            'file.required' => 'Please choose a file.',
            'file.max'      => 'The file is larger than 10 MB. Please send a smaller one.',
            'file.uploaded' => 'The file could not be received. It may be too large; the limit is 10 MB.',
        ]);

        $this->outputs->submit($registration, $day, $request->file('file'));

        return to_route('my-trainings.index');
    }

    public function withdraw(Request $request, int $participant, WithdrawalService $withdrawals): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Please tell us why you want to withdraw.'],
        )['reason'];

        $withdrawals->request($registration, $reason);

        return to_route('my-trainings.index');
    }

    public function requestRefund(Request $request, int $participant): RedirectResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);
        $data = $request->validate([
            'amount'         => ['required', ...RefundController::AMOUNT],
            'reason'         => ['required', 'string', 'max:500'],
            'account_name'   => ['required', 'string', 'max:160'],
            'bank_name'      => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'string', 'regex:/^[0-9][0-9 -]{4,28}[0-9]$/'],
        ], [
            'reason.required'         => 'Please tell us why you are asking for a refund.',
            'account_name.required'   => 'Please enter the name on the account.',
            'bank_name.required'      => 'Please enter the bank.',
            'account_number.required' => 'Please enter the account number.',
            'account_number.regex'    => 'Please enter the account number using digits only.',
            ...RefundController::MESSAGES,
        ]);

        $this->refunds->request($registration, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your refund request has been sent.']);

        return to_route('my-trainings.index');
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
        $changes = ['age' => ParticipantProfile::ageFrom($data['birthdate'])]
            + array_diff_key($data, ['location' => 0, 'birthdate' => 0]);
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

    /** The participant's own proof of payment, output or certificate. */
    public function file(Request $request, int $participant, string $file): SymfonyResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);

        $path = match ($file) {
            'proof'               => SecureStorage::resolveOutputPath($registration->proof_file),
            'day1', 'day2', 'day3', 'day4', 'day5' => SecureStorage::resolveOutputPath($registration->{$file . '_file'}),
            'earlier-certificate' => $this->certificates->earlierFile($registration),
            default               => SecureStorage::resolveCertificatePath($registration->cert_file),
        };

        $proof = $file === 'proof' && $path !== null
            ? ProofOfPaymentPdf::of($registration, $this->participants->trainingOf($registration), $path)
            : null;

        return $proof === null ? $this->privateFile($path) : response($proof, 200, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'inline; filename="proof-of-payment.pdf"',
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function calendar(Request $request, int $participant): SymfonyResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $registration = $this->registrations($email)->findOrFail($participant);
        $entry = CalendarEntry::of($registration, $this->participants->trainingOf($registration));
        abort_if($entry === null, 404, 'This training can no longer be added to a calendar.');

        return response($entry->ics(), 200, [
            'Content-Type'           => 'text/calendar; charset=utf-8',
            // Inline, so an iPhone offers to add it instead of saving a file.
            'Content-Disposition'    => 'inline; filename="training.ics"',
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function certificate(Request $request, int $certificate): SymfonyResponse
    {
        $email = $request->session()->get('participant_email');

        if ($email === null) {
            return to_route('my-trainings.index');
        }

        $mine = IssuedCertificate::query()
            ->whereIn('participant_id', $this->registrations($email)->select('id'))
            ->findOrFail($certificate);

        return $this->privateFile(SecureStorage::resolveCertificatePath($mine->file_path));
    }

    private function privateFile(?string $path): SymfonyResponse
    {
        abort_if($path === null, 404, 'That file is no longer available.');
        $response = response()->file($path, [
            'Content-Type'           => SecureStorage::mimeTypeFor($path),
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // Without a name, an Office file downloads as "day1".
        $response->setContentDisposition('inline', basename($path), (string) preg_replace('/[^\w.-]/', '_', basename($path)));
        // file() marks its response public, and this site sits behind a CDN.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** @return array<string,mixed> */
    private function present(Participant $p): array
    {
        $training = $this->participants->trainingOf($p);
        $inPerson = $this->attendance->applies($p, $training);
        // With no date on file, nobody can say it is over.
        $upcoming = ($p->training_end_date?->toDateString() ?? '9999') >= now('Asia/Manila')->toDateString();
        $canUpload = $this->canUpload($p);

        return [
            'id'             => $p->id,
            'name'           => $p->fullName(),
            'training'       => $p->training,
            'dates'          => $p->date_training,
            'starts'         => $p->training_start_date?->toDateString(),
            'ends'           => $p->training_end_date?->toDateString(),
            'upcoming'       => $upcoming,
            'state'          => RegistrationState::of($p, $this->certificates->isFree($training), $upcoming, $canUpload),
            'mode'           => $training?->mode,
            'venue'          => $training?->location,
            'joinLink'       => $upcoming ? $this->joinLink($p, $training) : null,
            'googleCalendar' => CalendarEntry::of($p, $training)?->google(),
            'fee'            => $training?->feeLabel(),
            'status'         => $p->status,
            'orno'           => $p->orno,
            'ordate'         => $p->ordate,
            'statusTraining' => $p->status_training,
            'hasProof'       => (string) $p->proof_file !== '',
            'canUpload'      => $canUpload,
            'withdrawing'    => $p->withdrawals()->pending()->exists(),
            'refund'         => $this->presentRefund($p),
            'canRefund'      => $this->refunds->canRequest($p),
            'mailedReceipt'  => $this->presentMailedReceipt($p),
            'canMailReceipt' => $this->mailedReceipts->canRequest($p),
            'canWithdraw'    => app(WithdrawalService::class)->canRequest($p),
            'hasCertificate' => SecureStorage::resolveCertificatePath($p->cert_file) !== null,
            'certificates'   => $p->certificates->map->summary()->all(),
            'earlierCertificate' => $this->certificates->hasEarlier($p),
            'attendance'     => $inPerson ? $this->attendance->days($p, $training) : null,
            'outputs'        => $training !== null && $this->outputs->applies($p, $training) ? $this->outputs->days($p, $training) : null,
            'evaluations'    => $training === null ? [] : array_map(
                fn (array $day): array => ['day' => $day['day'], 'date' => $day['date'], 'open' => $day['open'], 'done' => $day['done']],
                $this->evaluations->days($p, $training),
            ),
        ];
    }

    /** Only for those who are paid, free or on a promissory note. */
    private function joinLink(Participant $p, ?Training $training): ?string
    {
        $allowed = match ($p->status) {
            Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED => false,
            Participant::STATUS_PROMISSORY_NOTE                             => true,
            default => $p->hasPaid() || $this->certificates->isFree($training),
        };

        return $allowed ? $training?->joinLink() : null;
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
            actor: 'participant',
        );
    }

    /**
     * The latest request, without the bank account or who in the office moved it.
     *
     * @return array<string, mixed>|null
     */
    private function presentRefund(Participant $p): ?array
    {
        $refund = $p->refunds->last();

        return $refund === null ? null : [
            'id'      => $refund->id,
            'amount'  => $refund->amount,
            'label'   => $refund->status->label(),
            'history' => array_map(fn (array $step): array => Arr::except($step, 'by'), $this->refunds->history($refund)),
        ];
    }

    /**
     * The latest request, without who in the office moved it.
     *
     * @return array<string, mixed>|null
     */
    private function presentMailedReceipt(Participant $p): ?array
    {
        $receipt = $p->mailedReceipts->last();

        return $receipt === null ? null : [
            'id'        => $receipt->id,
            'address'   => $receipt->address,
            'courier'   => $receipt->courier,
            'tracking'  => $receipt->tracking_number,
            'canCancel' => $receipt->status === MailedReceiptStatus::Checking,
            'history'   => array_map(fn (array $step): array => Arr::except($step, 'by'), $this->mailedReceipts->history($receipt)),
        ];
    }
}
