<?php

namespace App\Http\Controllers;

use App\Http\Requests\Passwords\ChangePasswordRequest;
use App\Models\StaffUser;
use App\Rules\StaffPasswordPolicy;
use App\Support\StaffPasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A signed-in member of staff changing their own password.
 *
 * Port of admin/hrd/change_pw.php, which was the weaker of the legacy app's two
 * password-setting paths: it accepted ANY non-empty string, including a single
 * character, until both paths were pointed at one shared policy. That policy is
 * App\Rules\StaffPasswordPolicy here, and it is not optional on this route.
 *
 * Scope: this writes `password` and `password_changed_at` and nothing else.
 * There is deliberately no profile screen beside it — rewriting a staff row's
 * name or email, and deleting an account, both stay with the legacy admin (see
 * routes/settings.php).
 */
class StaffPasswordController extends Controller
{
    public function __construct(private readonly StaffPasswordService $passwords)
    {
    }

    public function edit(): Response
    {
        return Inertia::render('settings/Password', [
            // Surfaced so the form can state the rule instead of only failing
            // the request with it. Kept in one place: the rule class.
            'minLength' => StaffPasswordPolicy::MIN_LENGTH,
        ]);
    }

    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        /** @var StaffUser $staff */
        $staff = $request->user();

        $changed = $this->passwords->change(
            $staff,
            (string) $request->validated('current_password'),
            (string) $request->validated('password'),
        );

        if (! $changed) {
            // The service has already audited the failure. Same wording as the
            // legacy form so staff see one message across both applications.
            throw ValidationException::withMessages([
                'current_password' => 'Current password is incorrect.',
            ]);
        }

        // Keep THIS session signed in — only other, now-stale sessions should be
        // forced to re-authenticate, which password_changed_at takes care of on
        // the legacy side. Regenerating the id means a session fixated before
        // the change cannot ride along after it.
        $request->session()->regenerate();

        return back()->with('status', 'Your password has been changed.');
    }
}
