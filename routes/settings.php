<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Settings
|--------------------------------------------------------------------------
|
| Appearance only. The starter kit's PROFILE screen was removed rather than left
| in place, because staff accounts live in the legacy `users_cscncr` table and
| otrs_v2 may write a password to that row and nothing else (see
| App\Models\StaffUser):
|
|   settings/profile  (PATCH)  would rewrite name/email on the legacy row.
|   settings/profile  (DELETE) would DELETE a staff account outright — the most
|                              dangerous of the two, and reachable by any
|                              signed-in user for their own account.
|
| Both stay with the legacy admin, and StaffAuthTest fails if either returns.
|
| settings/password (GET, PUT) DOES now exist, but it is not the starter kit's
| route and it is not registered here — it belongs to the password module, in
| routes/passwords.php, and goes through App\Rules\StaffPasswordPolicy (12
| chars, not the username, no obvious passwords) and AuditLog. The starter kit's
| version did neither, which is why it was removed in the first place.
*/

Route::middleware('auth')->prefix('admin')->group(function () {
    // No leading slash: 'to()' resolves a relative path against the app root, which
    // carries the /otrs_v2/public mount. A literal '/settings/appearance' would
    // resolve against the DOMAIN root and land on the legacy site.
    Route::redirect('settings', 'admin/settings/appearance');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
