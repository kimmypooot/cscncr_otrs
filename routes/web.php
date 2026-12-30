<?php

use App\Http\Controllers\AddParticipantController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\ChooseTrainingController;
use App\Http\Controllers\CollectingOfficerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentLifecycleController;
use App\Http\Controllers\DocumentSubmissionController;
use App\Http\Controllers\EventPageController;
use App\Http\Controllers\GroupRegistrationController;
use App\Http\Controllers\ManageParticipantsController;
use App\Http\Controllers\MyTrainingsController;
use App\Http\Controllers\ParticipantBulkController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\ParticipantNoticeController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TrainingNameController;
use App\Http\Controllers\TrainingProgrammeController;
use App\Http\Controllers\TrainingPublicationController;
use App\Http\Controllers\TrainingReminderController;
use App\Http\Controllers\UndoController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\WaitlistController;
use App\Http\Middleware\NoIndex;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Public site. No auth. Everything here is filtered by
 * Training::scopePublished(), mirroring the legacy site's single publish gate.
 *
 * `maintenance` closes these pages when HRD switches maintenance on in the
 * legacy admin. The flag is a shared `system_settings` row, so one switch
 * governs both applications — before this, closing the legacy site left
 * otrs_v2 open and people kept registering through it. Authenticated staff
 * bypass the gate.
 *
 * The catalogue, the landing page and registration are gated, matching the 19
 * pages the legacy guards. /verify and /document-submission are deliberately
 * NOT, also matching it: confirming a printed document is genuine has nothing
 * to do with whether registration is open. Neither are the login and
 * password-reset routes — staff have to be able to sign in to switch it back
 * off.
 */
Route::middleware('maintenance')->group(function () {
    Route::get('/', [PublicSiteController::class, 'landing'])->name('home');
    Route::get('trainings', [PublicSiteController::class, 'trainings'])->name('trainings.index');
    Route::get('trainings/{training}', [PublicSiteController::class, 'show'])->whereNumber('training')->name('trainings.show');

    /*
     * Registration. Public, so the protections are CSRF, a per-IP rate limit,
     * closed-vocabulary validation, and a capacity check taken under a row lock.
     * The confirmation page reads only flashed session data, so it discloses
     * nothing on reload or if its URL is shared.
     */
    Route::get('trainings/{training}/register', [RegistrationController::class, 'create'])
        ->whereNumber('training')
        ->name('registration.create');
    Route::post('trainings/{training}/register', [RegistrationController::class, 'store'])
        ->whereNumber('training')
        ->name('registration.store');
    Route::get('registration/confirmed', [RegistrationController::class, 'confirmed'])
        ->name('registration.confirmed');

    /*
     * The participant's account, opened with a code sent to the email address
     * they registered with. Linked everywhere as /proof_payment, the legacy
     * address, which redirects here.
     */
    Route::get('participant/login', [MyTrainingsController::class, 'loginPage'])->middleware(NoIndex::class)->name('my-trainings.login');
    // Must match the address registered in Google Cloud Console and in config/services.php.
    Route::get('participant/google/callback', [MyTrainingsController::class, 'googleCallback'])->middleware([NoIndex::class, 'throttle:100,5'])->name('my-trainings.google.callback');
    Route::middleware(NoIndex::class)->prefix('participant/my-trainings')->name('my-trainings.')->group(function () {
        // One count per address for this whole group, and a venue full of participants
        // shares one address. The per-email limits are in the controller.
        Route::get('/', [MyTrainingsController::class, 'index'])->name('index');
        Route::get('register', [MyTrainingsController::class, 'register'])->name('register');
        Route::get('forgot-password', [MyTrainingsController::class, 'forgot'])->name('forgot');
        Route::post('log-in', [MyTrainingsController::class, 'logIn'])->middleware('throttle:100,5')->name('log-in');
        Route::get('password', [MyTrainingsController::class, 'password'])->name('password');
        Route::post('password', [MyTrainingsController::class, 'updatePassword'])->middleware('throttle:100,5')->name('password.update');
        Route::post('code', [MyTrainingsController::class, 'sendCode'])->middleware('throttle:100,5')->name('code');
        Route::post('sign-in', [MyTrainingsController::class, 'signIn'])->middleware('throttle:100,5')->name('sign-in');
        Route::post('sign-out', [MyTrainingsController::class, 'signOut'])->name('sign-out');
        Route::get('google', [MyTrainingsController::class, 'google'])->middleware('throttle:100,5')->name('google');
        Route::post('notifications/read', [MyTrainingsController::class, 'readNotifications'])->name('notifications.read');
        Route::get('offered', [PublicSiteController::class, 'offered'])->name('offered');
        Route::post('waitlist/{training}', [WaitlistController::class, 'join'])->whereNumber('training')->middleware('throttle:30,5')->name('waitlist.join');
        Route::delete('waitlist/{slotRequest}', [WaitlistController::class, 'leave'])->whereNumber('slotRequest')->name('waitlist.leave');
        Route::get('group/{training}', [GroupRegistrationController::class, 'create'])->whereNumber('training')->name('group.create');
        Route::post('group/{training}', [GroupRegistrationController::class, 'store'])->whereNumber('training')->middleware('throttle:10,10')->name('group.store');
        Route::delete('group/people/{slotRequest}', [GroupRegistrationController::class, 'destroy'])->whereNumber('slotRequest')->name('group.destroy');
        Route::get('profile', [MyTrainingsController::class, 'profile'])->name('profile');
        Route::post('profile', [MyTrainingsController::class, 'updateProfile'])->middleware('throttle:100,5')->name('profile.update');
        // Reached from the code of an online session, below.
        Route::get('check-in', [CheckInController::class, 'show'])->name('check-in');
        Route::post('{participant}/check-in', [CheckInController::class, 'store'])->whereNumber('participant')->name('check-in.store');
        Route::get('qr-code/image', [MyTrainingsController::class, 'qr'])->name('qr');
        // Pages that moved. Emails and bookmarks still point at them.
        Route::get('trainings', fn (Request $request) => to_route('my-trainings.index', $request->only('upload')));
        Route::get('qr-code', fn () => to_route('my-trainings.section', 'account'));
        Route::get('{section}', [MyTrainingsController::class, 'section'])
            ->whereIn('section', array_keys(MyTrainingsController::SECTIONS))
            ->name('section');
        Route::get('certificates/{certificate}', [MyTrainingsController::class, 'certificate'])->whereNumber('certificate')->name('certificate');
        Route::get('{participant}/files/{file}', [MyTrainingsController::class, 'file'])
            ->whereNumber('participant')
            ->whereIn('file', ['proof', 'certificate', 'earlier-certificate', 'day1', 'day2', 'day3', 'day4', 'day5'])
            ->name('file');
        Route::get('{participant}/calendar', [MyTrainingsController::class, 'calendar'])->whereNumber('participant')->name('calendar');
        Route::post('{participant}/proof', [MyTrainingsController::class, 'uploadProof'])
            ->whereNumber('participant')
            ->middleware('throttle:100,5')
            ->name('proof');
        Route::post('{participant}/outputs/{day}', [MyTrainingsController::class, 'uploadOutput'])
            ->whereNumber('participant')
            ->where('day', '[1-5]')
            ->middleware('throttle:100,5')
            ->name('output');
        Route::post('{participant}/withdraw', [MyTrainingsController::class, 'withdraw'])
            ->whereNumber('participant')
            ->middleware('throttle:100,5')
            ->name('withdraw');
        Route::post('{participant}/refund', [MyTrainingsController::class, 'requestRefund'])
            ->whereNumber('participant')
            ->middleware('throttle:100,5')
            ->name('refund');
    });

    Route::get('check-in/{training}/{slot}/{code}', [CheckInController::class, 'scan'])
        ->whereNumber(['training', 'slot'])
        ->middleware(NoIndex::class)
        ->name('check-in');
});

Route::middleware(['auth'])->prefix('admin')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('search', SearchController::class)->name('search');
    Route::inertia('help', 'Help')->name('help');
    Route::post('undo', UndoController::class)->name('undo');
    Route::post('trainings/{training}/remind', TrainingReminderController::class)
        ->whereNumber('training')
        ->middleware('throttle:10,1')
        ->name('trainings.remind');

    /*
     * Document Management — HRD ONLY.
     *
     * The 'hrd' middleware is load-bearing: every account in users_cscncr can
     * sign in, including 24 field-office accounts, and without it any of them
     * could read, edit, revoke and delete documents. The legacy app guards
     * admin/hrd/ the same way.
     */
    Route::middleware('hrd')->group(function () {
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/create', [DocumentController::class, 'create'])->name('documents.create');
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::get('documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
        Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
        Route::get('documents/{document}/file', [DocumentController::class, 'file'])->middleware('throttle:60,1')->name('documents.file');
        Route::post('documents/{document}/regenerate-qr', [DocumentController::class, 'regenerateQr'])->middleware('throttle:20,1')->name('documents.regenerate-qr');

        /*
         * Lifecycle transitions. POST, not GET — each one changes state, and a
         * prefetcher or a crawler following a GET link must never be able to
         * activate or revoke a document.
         */
        Route::post('documents/{document}/activate', [DocumentLifecycleController::class, 'activate'])->name('documents.activate');
        Route::post('documents/{document}/archive', [DocumentLifecycleController::class, 'archive'])->name('documents.archive');
        Route::post('documents/{document}/revoke', [DocumentLifecycleController::class, 'revoke'])->name('documents.revoke');
        Route::post('documents/{document}/restore', [DocumentLifecycleController::class, 'restore'])->name('documents.restore');
        Route::delete('documents/{document}', [DocumentLifecycleController::class, 'destroy'])->name('documents.destroy');
    });

    /*
     * Participants.
     *
     * NOT 'hrd'-gated: field offices manage their own registrations, which is
     * most of what the legacy admin/ half exists for. Isolation comes from two
     * layers instead — Participant::scopeVisibleTo() on every list, and a
     * per-record ownership check inside ParticipantService on every action,
     * since a scoped list does not stop someone posting another office's id.
     *
     * Transfers are the exception: HRD only, because moving someone into
     * another office's programme crosses the boundary by definition.
     */
    Route::get('trainings/{training}/participants', [ParticipantController::class, 'index'])
        ->whereNumber('training')
        ->name('participants.index');

    // Scoped per participant like the routes below. Throttled: each one sends real mail.
    Route::post('trainings/{training}/participants/notify', ParticipantNoticeController::class)
        ->whereNumber('training')
        ->middleware('throttle:10,1')
        ->name('participants.notify');

    Route::get('trainings/{training}/participants/export', [ParticipantBulkController::class, 'export'])
        ->whereNumber('training')
        ->name('participants.export');

    Route::post('trainings/{training}/participants/payment', [ParticipantBulkController::class, 'payment'])
        ->whereNumber('training')
        ->middleware('throttle:10,1')
        ->name('participants.group-payment');

    Route::post('trainings/{training}/participants/{participant}/attendance', [ParticipantController::class, 'attendance'])
        ->whereNumber(['training', 'participant'])
        ->name('participants.attendance');

    Route::post('trainings/{training}/participants/camera', [ParticipantController::class, 'camera'])
        ->whereNumber('training')
        ->name('participants.camera');

    Route::post('participants/{participant}/supervisory-document/verify', [ParticipantController::class, 'verifyDocument'])
        ->whereNumber('participant')
        ->name('participants.verify-document');

    Route::middleware('hrd')->whereNumber('training')->group(function () {
        Route::get('trainings/{training}/event-page', [EventPageController::class, 'edit'])->name('event-page.edit');
        Route::post('trainings/{training}/event-page', [EventPageController::class, 'update'])->name('event-page.update');
        Route::get('trainings/{training}/participants/create', [AddParticipantController::class, 'create'])
            ->name('participants.create');
        Route::post('trainings/{training}/participants', [AddParticipantController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('participants.store');
        Route::post('trainings/{training}/participants/training-status', [ParticipantBulkController::class, 'trainingStatus'])
            ->name('participants.training-status');
        Route::post('trainings/{training}/participants/reschedule', [ParticipantBulkController::class, 'reschedule'])
            ->name('participants.reschedule');
        Route::get('trainings/{training}/check-in-code', [CheckInController::class, 'code'])
            ->name('participants.check-in-code');
    });

    Route::get('participants/{participant}', [ParticipantController::class, 'show'])
        ->whereNumber('participant')
        ->name('participants.show');

    Route::put('participants/{participant}', [ParticipantController::class, 'update'])
        ->whereNumber('participant')
        ->name('participants.update');

    // The sidebar's way to pages that belong to one training.
    Route::get('attendance', [ChooseTrainingController::class, 'attendance'])->name('choose.attendance');
    Route::get('training-outputs', [ChooseTrainingController::class, 'outputs'])->name('choose.outputs');
    Route::get('training-evaluations', [ChooseTrainingController::class, 'evaluations'])->middleware('hrd')->name('choose.evaluations');
    Route::get('training-certificates', [ChooseTrainingController::class, 'certificates'])->middleware('hrd')->name('choose.certificates');

    // Printed and saved by participants as their permanent QR code: this address and
    // APP_KEY must not change, or every code already given out stops working.
    Route::get('attendance/account/{profile}/{code}', [AttendanceController::class, 'scan'])
        ->whereNumber('profile')
        ->name('attendance.scan');
    Route::get('attendance/{participant}/{code}', [AttendanceController::class, 'show'])
        ->whereNumber('participant')
        ->name('attendance.show');
    Route::post('attendance/{participant}/{code}', [AttendanceController::class, 'store'])
        ->whereNumber('participant')
        ->name('attendance.store');

    Route::post('participants/{participant}/payment', [ParticipantController::class, 'recordPayment'])
        ->whereNumber('participant')
        ->name('participants.payment');

    Route::post('participants/{participant}/withdrawal', [ParticipantController::class, 'decideWithdrawal'])
        ->whereNumber('participant')
        ->name('participants.withdrawal');

    Route::delete('participants/{participant}/proof', [ParticipantController::class, 'destroyProof'])
        ->whereNumber('participant')
        ->name('participants.proof.destroy');

    Route::delete('participants/{participant}', [ParticipantController::class, 'destroy'])
        ->whereNumber('participant')
        ->name('participants.destroy');

    Route::post('participants/transfer', [ParticipantController::class, 'transfer'])
        ->name('participants.transfer');

    /*
     * Uploaded files. The only read path to bytes that live outside the web
     * root; {slot} names a column from a closed list, never a path.
     */
    Route::get('participants/{participant}/files/{slot}', [ParticipantController::class, 'file'])
        ->whereNumber('participant')
        ->whereAlphaNumeric('slot')
        ->name('participants.file');
});

/*
 * Public document authenticity verification. No auth, no session requirement.
 *
 * The token is constrained to 64 hex characters at the route level so a
 * malformed one is a routing miss and never reaches the controller or the
 * database — the same shape the legacy .htaccess rewrite enforced for
 * /verify/{token}.
 */
/*
 * Bare /verify, with no token.
 *
 * The masthead and footer link here, and a token is scanned from a printed
 * document rather than typed (it is 64 hex characters), so there is nothing
 * useful to put behind a text field. This explains what verification means and
 * where the code comes from, instead of showing a not-found state to someone
 * who has not got a document in front of them.
 */
Route::get('verify', fn () => Inertia::render('verify/Landing'))->name('verification.about');

// Outside the maintenance gate: it holds the contact details. /help is the staff guide.
Route::inertia('help-and-contact', 'public/Help')->name('public.help');
// Also outside it: Google's sign-in consent screen links to both.
Route::inertia('privacy-policy', 'public/PrivacyPolicy')->name('public.privacy');
Route::inertia('terms-of-service', 'public/Terms')->name('public.terms');

Route::get('verify/{token}', VerificationController::class)
    ->where('token', '[a-f0-9]{64}')
    ->name('documents.verify');

/*
 * ===========================================================================
 * Training programme management — HRD ONLY. Port of admin/hrd/index-trng.php.
 * ===========================================================================
 *
 * Mounted at /programmes, deliberately NOT under /trainings: that prefix is the
 * PUBLIC catalogue and its registration flow, and keeping the management screen
 * off it means no auth-gated path can ever be one typo away from a public one.
 *
 * 'hrd' on every route. A field office manages its own registrations
 * (participants.*, above, which is why those are not hrd-gated) but does not own
 * the catalogue — one programme is offered to all 24 offices at once, and
 * `trainings` has no tenant column that could scope it per office in any case.
 *
 * Publishing is its own pair of routes rather than a field on the edit form,
 * because `trainings.status` is the public publish gate: 'Active' puts a
 * programme in front of the internet and opens registration. POST/DELETE, never
 * GET, so no prefetcher or crawler can trip it.
 */
Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function () {
    // Every person across all offices, so HRD only, unlike participants.index.
    // Not /admin/participants: the old OTRS has a page there, and the root .htaccess serves it first.
    Route::get('all-participants', ManageParticipantsController::class)->name('participants.manage');
    Route::get('participants/create', [ChooseTrainingController::class, 'participants'])->name('choose.participants');
    Route::put('participants/{participant}/person', [ParticipantController::class, 'updatePerson'])
        ->whereNumber('participant')
        ->name('participants.update-person');

    Route::get('training-names', [TrainingNameController::class, 'index'])->name('training-names.index');
    Route::post('training-names', [TrainingNameController::class, 'store'])->name('training-names.store');
    Route::put('training-names/{trainingName}', [TrainingNameController::class, 'update'])
        ->whereNumber('trainingName')
        ->name('training-names.update');
    Route::delete('training-names/{trainingName}', [TrainingNameController::class, 'destroy'])
        ->whereNumber('trainingName')
        ->name('training-names.destroy');

    Route::get('programmes', [TrainingProgrammeController::class, 'index'])
        ->name('programmes.index');
    Route::get('programmes/create', [TrainingProgrammeController::class, 'create'])
        ->name('programmes.create');
    Route::post('programmes', [TrainingProgrammeController::class, 'store'])
        ->name('programmes.store');
    Route::post('programmes/apply-status', [TrainingProgrammeController::class, 'applyStatus'])
        ->name('programmes.apply-status');
    Route::get('programmes/{training}/edit', [TrainingProgrammeController::class, 'edit'])
        ->whereNumber('training')
        ->name('programmes.edit');
    Route::put('programmes/{training}', [TrainingProgrammeController::class, 'update'])
        ->whereNumber('training')
        ->name('programmes.update');
    Route::delete('programmes/{training}', [TrainingProgrammeController::class, 'destroy'])
        ->whereNumber('training')
        ->name('programmes.destroy');

    Route::post('programmes/{training}/publish', [TrainingPublicationController::class, 'store'])
        ->whereNumber('training')
        ->name('programmes.publish');
    Route::delete('programmes/{training}/publish', [TrainingPublicationController::class, 'destroy'])
        ->whereNumber('training')
        ->name('programmes.unpublish');
});

require __DIR__ . '/settings.php';

/*
|--------------------------------------------------------------------------
| Collecting officers — HRD ONLY
|--------------------------------------------------------------------------
|
| Port of the legacy admin/hrd/index-co.php and its add_co/update_co/delete_co
| endpoints. These are the CSC staff authorised to receive training payments;
| their names are written onto participant rows and printed on receipts.
|
| 'hrd' is load-bearing, not decorative. A field office PICKS a collecting
| officer when it records a payment (legacy fetch_co_dropdown.php, locked to
| the caller's own office), but the list itself spans all 25 offices and is not
| one office's to edit. The middleware also runs before route-model binding, so
| a field office cannot tell a real officer id (403) from a missing one (404).
|
| Writes are POST/PUT/DELETE rather than the legacy all-POST AJAX, and the
| destructive one is refused outright when it would strand a receipt — see
| CollectingOfficerService for that rule and why it is this one.
|
| The controller is referenced by its fully-qualified name rather than a `use`
| at the top of the file so that this module occupies exactly one contiguous
| block here — several modules are being ported into this file concurrently and
| the import list is the one part of it everybody would otherwise touch.
*/
Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function () {
    $controller = CollectingOfficerController::class;

    Route::get('collecting-officers', [$controller, 'index'])
        ->name('collecting-officers.index');

    Route::post('collecting-officers', [$controller, 'store'])
        ->name('collecting-officers.store');

    Route::put('collecting-officers/{officer}', [$controller, 'update'])
        ->whereNumber('officer')
        ->name('collecting-officers.update');

    Route::delete('collecting-officers/{officer}', [$controller, 'destroy'])
        ->whereNumber('officer')
        ->name('collecting-officers.destroy');
});

/*
|--------------------------------------------------------------------------
| External document submission intake — PUBLIC
|--------------------------------------------------------------------------
|
| Port of the legacy dokumento.php and its three handlers. Lets another CSC NCR
| division get a document into HRD's control log without an HRD account.
|
| NO 'auth' and NO 'hrd' middleware, deliberately. In their place:
|
|   - a shared passphrase, checked in every request class
|     (DocumentSubmissionService::accessCodeMatches). Not a login: it identifies
|     nobody and a division shares it.
|   - the throttle limits below, as MIDDLEWARE rather than inside the controller
|     — middleware runs before validation, so the limit is reached before the
|     passphrase is tested rather than after it, which is the only ordering that
|     slows a brute force down. The numbers mirror the legacy endpoints'.
|   - CSRF, from the 'web' group.
|   - and the guarantee neither of those gives: every submission lands as DRAFT
|     and cannot present as a verified record until HRD activates it.
|
| Fully-qualified controller rather than a `use` at the top of this file:
| several modules are being ported into web.php concurrently and the import list
| is the one part of it everybody would otherwise touch.
*/
Route::prefix('document-submission')->name('document-submission.')
    ->middleware(NoIndex::class)
    ->group(function () {
        $controller = DocumentSubmissionController::class;

        Route::get('/', [$controller, 'create'])
            ->middleware('throttle:30,1')
            ->name('create');

        /*
         * The receipt. Renders flashed session data only and never looks a
         * submission up, so a reload or a shared link discloses nothing.
         */
        Route::get('received', [$controller, 'received'])->name('received');

        // One count for the three forms below: each of them tests the passphrase.

        // "Encode Document": creates a DRAFT entry, its token and its QR.
        Route::post('/', [$controller, 'store'])
            ->middleware('throttle:10,5,document-intake')
            ->name('store');

        // "Upload Document": find an entry encoded earlier, then attach its file.
        Route::post('lookup', [$controller, 'lookup'])
            ->middleware('throttle:30,5,document-intake')
            ->name('lookup');

        Route::post('upload', [$controller, 'upload'])
            ->middleware('throttle:20,5,document-intake')
            ->name('upload');
    });
