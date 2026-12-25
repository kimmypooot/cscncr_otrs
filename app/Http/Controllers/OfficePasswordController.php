<?php

namespace App\Http\Controllers;

use App\Http\Requests\Passwords\SetOfficePasswordRequest;
use App\Models\StaffUser;
use App\Rules\StaffPasswordPolicy;
use App\Support\Office;
use App\Support\StaffPasswordService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HRD setting the field offices' passwords.
 *
 * Takes the place of admin/hrd/pw-mgmt.php, which despite its title never set
 * a password: it edited username, name and email, and its save has not worked
 * because the form never fills in the account id. This does what the title
 * says, and only that — the other columns are outside otrs_v2's write grant
 * (see StaffPasswordService).
 *
 * It matters because the emailed reset link cannot help these accounts: on
 * 2026-12-23 all 24 of them had a blank `email`.
 */
class OfficePasswordController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('staff-passwords/Index', [
            'accounts' => StaffUser::query()
                ->where('role', 'user')
                ->orderBy('name')
                ->get()
                ->map(fn (StaffUser $staff): array => [
                    'id'        => $staff->id,
                    'username'  => $staff->username,
                    'name'      => $staff->name,
                    'office'    => Office::label($staff->type),
                    'hasEmail'  => trim((string) $staff->email) !== '',
                    'changedAt' => $staff->password_changed_at
                        ? CarbonImmutable::parse($staff->password_changed_at)->format('j M Y')
                        : null,
                ]),
            'minLength' => StaffPasswordPolicy::MIN_LENGTH,
        ]);
    }

    public function update(
        SetOfficePasswordRequest $request,
        StaffUser $staff,
        StaffPasswordService $passwords,
    ): RedirectResponse {
        // Field offices only. HRD changes its own password through
        // settings/password, which demands the current one; allowing it here
        // would let an unattended HRD session skip that.
        abort_unless($staff->role === 'user', 404);

        $passwords->setForOffice($staff, (string) $request->validated('password'));

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => 'New password set for ' . $staff->username . '. Any open session on that account has been signed out.',
        ]);

        return back();
    }
}
