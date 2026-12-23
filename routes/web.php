<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentLifecycleController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Public site. No auth. Everything here is filtered by
 * Training::scopePublished(), mirroring the legacy site's single publish gate.
 */
Route::get('/', [PublicSiteController::class, 'landing'])->name('home');
Route::get('trainings', [PublicSiteController::class, 'trainings'])->name('trainings.index');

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

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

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

    Route::get('participants/{participant}', [ParticipantController::class, 'show'])
        ->whereNumber('participant')
        ->name('participants.show');

    Route::put('participants/{participant}', [ParticipantController::class, 'update'])
        ->whereNumber('participant')
        ->name('participants.update');

    Route::post('participants/{participant}/payment', [ParticipantController::class, 'recordPayment'])
        ->whereNumber('participant')
        ->name('participants.payment');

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

Route::get('verify/{token}', VerificationController::class)
    ->where('token', '[a-f0-9]{64}')
    ->name('documents.verify');

require __DIR__.'/settings.php';
