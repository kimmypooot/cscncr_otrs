<?php

/*
|--------------------------------------------------------------------------
| Password management
|--------------------------------------------------------------------------
|
| Owned by the password module. Kept in its own file rather than in web.php so
| that concurrent work on separate modules cannot clobber a shared file.
|
| These are the ONLY routes permitted to write to `users_cscncr`, and they write
| `password` and `password_changed_at` only — see App\Support\StaffPasswordService
| for the scope of that grant. Self-service registration and account deletion
| stay disabled; so does profile rewriting. See config/fortify.php and
| routes/settings.php, and StaffAuthTest, which fails if any of them returns.
|
| Three flows, ported from the legacy admin:
|
|   admin/hrd/change_pw.php   -> GET|PUT settings/password   (signed in)
|   admin/hrd/pw-mgmt.php     -> GET|PUT staff-passwords     (HRD, for an office)
|   admin/forgot_pw.php       -> GET|POST forgot-password    (locked out)
|   admin/reset_password.php  -> GET|POST reset-password     (locked out)
|
| RATE LIMITING is two-layered, mirroring Security::rateLimit(). The `throttle`
| middleware here is the LOOSER PER-IP NET — it keys on the authenticated user
| when there is one and on the client IP otherwise, which is exactly the legacy
| keying. The tighter per-identity and per-token guards live in the controllers,
| because they need the submitted username/token to key on. Keying on IP alone
| is what used to throttle an entire office sharing one NAT.
*/

use App\Http\Controllers\OfficePasswordController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\StaffPasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('admin')->group(function (): void {
    Route::get('settings/password', [StaffPasswordController::class, 'edit'])
        ->name('password.edit');

    // Throttled at the legacy figure for this form: Security::rateLimit(
    // 'change_pw', 10, 300). Authenticated, so `throttle` keys on the user id —
    // the current-password field is the thing being guessed, and the guesser is
    // inside somebody's session.
    Route::put('settings/password', [StaffPasswordController::class, 'update'])
        ->middleware('throttle:10,5')
        ->name('password.update');
});

Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function (): void {
    Route::get('staff-passwords', [OfficePasswordController::class, 'index'])
        ->name('staff-passwords.index');

    Route::put('staff-passwords/{staff}', [OfficePasswordController::class, 'update'])
        ->whereNumber('staff')
        ->middleware('throttle:30,5')
        ->name('staff-passwords.update');
});

Route::middleware('guest')->group(function (): void {
    Route::get('forgot-password', [PasswordResetController::class, 'request'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:20,10')
        ->name('password.email');

    /*
     * The token is constrained to 64 hex characters at the route level, the
     * same way /verify/{token} is, so a malformed one is a routing miss and
     * never reaches the controller or the database.
     */
    Route::get('reset-password/{token}', [PasswordResetController::class, 'reset'])
        ->where('token', '[a-f0-9]{64}')
        ->middleware('throttle:20,10')
        ->name('password.reset');

    Route::post('reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:20,10')
        ->name('password.store');
});
