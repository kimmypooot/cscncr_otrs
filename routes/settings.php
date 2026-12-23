<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Settings
|--------------------------------------------------------------------------
|
| Only appearance remains. The starter kit's profile and security screens were
| removed rather than left in place, because staff accounts live in the legacy
| `users_cscncr` table which otrs_v2 treats as READ-ONLY (see
| App\Models\StaffUser):
|
|   settings/profile  (PATCH)  would rewrite name/email on the legacy row.
|   settings/profile  (DELETE) would DELETE a staff account outright — the most
|                              dangerous of the three, and reachable by any
|                              signed-in user for their own account.
|   settings/password (PUT)    would set a password without the legacy password
|                              policy (12 chars, not the username, no obvious
|                              passwords) and without an AuditLog entry.
|
| Account changes stay in the legacy admin, which enforces all of the above.
| Re-adding any of these means porting the policy and the audit entry too.
*/

Route::middleware('auth')->group(function () {
    Route::redirect('settings', '/settings/appearance');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
