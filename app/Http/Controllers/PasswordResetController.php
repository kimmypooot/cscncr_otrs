<?php

namespace App\Http\Controllers;

use App\Http\Requests\Passwords\ForgotPasswordRequest;
use App\Http\Requests\Passwords\ResetPasswordRequest;
use App\Mail\StaffPasswordResetLink;
use App\Models\EmailLog;
use App\Models\StaffUser;
use App\Rules\StaffPasswordPolicy;
use App\Services\AuditLog;
use App\Support\PasswordResetTokens;
use App\Support\StaffPasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self-service password reset for a member of staff who is locked out.
 *
 * Port of admin/forgot_pw.php + admin/reset_password.php. Four properties are
 * load-bearing and each one is there because of a specific past defect:
 *
 *  1. THE REQUEST FORM NEVER CHANGES A PASSWORD. It only ever emails a
 *     time-limited link. An earlier revision of forgot_pw.php reset the
 *     password outright as soon as a username+email pair matched, before any
 *     proof the requester controlled that inbox — so anyone who guessed a valid
 *     pair could force-reset that account on the spot.
 *
 *  2. IT NEVER DISCLOSES WHETHER AN ACCOUNT EXISTS. A matched pair and an
 *     unmatched pair produce the identical response. The same revision returned
 *     a distinct "Invalid Username or Email" message, which turned the form into
 *     an oracle for valid username/email pairs.
 *
 *  3. ONLY A HASH OF THE TOKEN IS STORED (App\Support\PasswordResetTokens).
 *
 *  4. RATE LIMITING IS TWO-LAYERED, mirroring Security::rateLimit(): a tight
 *     per-identity guard plus a looser per-IP net. Keying on IP alone is what
 *     made every member of staff behind one office NAT share a single bucket,
 *     so ordinary concurrent use throttled the whole office. The per-IP net
 *     here is the `throttle` middleware on the routes; the per-identity guard
 *     is below.
 */
class PasswordResetController extends Controller
{
    /** Reset requests per username per window, matching the legacy limit of 5. */
    private const REQUESTS_PER_IDENTITY = 5;

    /** Attempts to submit a new password for one token, matching the legacy 10. */
    private const ATTEMPTS_PER_TOKEN = 10;

    /**
     * Ten minutes rather than the legacy sixty seconds. The legacy window is
     * short because its counter lives in a MySQL table that it wants to keep
     * small; this one is in the cache, and a longer window is what actually
     * makes repeated probing expensive. Matches RegistrationController.
     */
    private const DECAY_SECONDS = 600;

    public function __construct(
        private readonly PasswordResetTokens $tokens,
        private readonly StaffPasswordService $passwords,
    ) {}

    // =====================================================================
    // REQUESTING A LINK
    // =====================================================================

    public function request(): Response
    {
        return Inertia::render('auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    /**
     * Issue and email a link — or silently do nothing, indistinguishably.
     *
     * What the requester types is a USERNAME (what they sign in with, and all
     * they are likely to remember) plus the email address already on their
     * record. Both must match the same row. The link is only ever sent to the
     * address stored on that row, never to the address that was typed, so a
     * requester who guesses a username cannot have a link delivered elsewhere.
     */
    public function email(ForgotPasswordRequest $request): RedirectResponse
    {
        $username = (string) $request->validated('username');

        // Per-identity guard. Keyed on the submitted username whether or not it
        // exists, so being throttled says nothing about the account either.
        $key = 'password-reset-request:' . mb_strtolower($username);

        if (RateLimiter::tooManyAttempts($key, self::REQUESTS_PER_IDENTITY)) {
            return back()->withErrors([
                'username' => 'Too many reset requests for this account. Try again in a few minutes.',
            ]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $staff = $this->findStaff($username, (string) $request->validated('email'));

        if ($staff !== null) {
            $this->sendLink($staff, $request->ip());
        }

        // The ONE response. Note it does not echo the submitted address back
        // either: repeating input is harmless in itself, but keeping the two
        // branches byte-identical removes any chance of them drifting apart.
        return back()->with(
            'status',
            'If those details match an account, a reset link has been sent to the '
            . 'email address on record. The link expires in '
            . PasswordResetTokens::TTL_MINUTES . ' minutes.',
        );
    }

    // =====================================================================
    // USING A LINK
    // =====================================================================

    /**
     * The new-password form.
     *
     * Resolving the token up front lets the page say the link has expired
     * instead of accepting a password and then refusing it. This discloses
     * nothing: a token is 256 bits, so "that one is not valid" is not an answer
     * anybody can make use of.
     */
    public function reset(string $token): Response
    {
        return Inertia::render('auth/ResetPassword', [
            'token'     => $token,
            'validLink' => $this->tokens->find($token) !== null,
            'minLength' => StaffPasswordPolicy::MIN_LENGTH,
        ]);
    }

    public function update(ResetPasswordRequest $request): RedirectResponse
    {
        $token = (string) $request->validated('token');

        // Per-token guard, keyed on the token's HASH so the raw value never
        // reaches the cache store. Each link is already a unique per-user
        // secret, so this is about one link being hammered, not about
        // enumerating links.
        $key = 'password-reset:' . PasswordResetTokens::hash($token);

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_TOKEN)) {
            return back()->withErrors([
                'password' => 'Too many attempts with this link. Request a new one.',
            ]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $staff = $request->resolvedStaff();

        if ($staff === null) {
            AuditLog::record(
                'PASSWORD_RESET_FAILED',
                'user',
                null,
                detail: 'Reset attempted with an invalid, used or expired token (otrs_v2)',
            );

            return back()->withErrors([
                'token' => 'This reset link is invalid or has expired. Please request a new one.',
            ]);
        }

        $this->passwords->resetWithToken($staff, (string) $request->validated('password'));

        // Back to the sign-in page rather than straight into the application.
        // Whoever opened the link has proved control of the mailbox, not
        // knowledge of the new password — the person typing it next should be
        // the one who knows it.
        return to_route('login')->with(
            'status',
            'Your password has been reset. Please sign in with your new password.',
        );
    }

    // =====================================================================

    /**
     * Both halves must match one row.
     *
     * LOWER() on both sides rather than relying on the column collation:
     * users_cscncr is latin1_swedish_ci and therefore case-insensitive in
     * MySQL, but this query must behave the same under test on SQLite, where
     * `=` is not.
     */
    private function findStaff(string $username, string $email): ?StaffUser
    {
        return StaffUser::query()
            ->whereRaw('LOWER(username) = ?', [mb_strtolower(trim($username))])
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])
            ->first();
    }

    private function sendLink(StaffUser $staff, ?string $ip): void
    {
        $rawToken = $this->tokens->issue((int) $staff->id, $ip);

        AuditLog::record(
            'PASSWORD_RESET_REQUESTED',
            'user',
            $staff->id,
            // Actor stays 'anonymous': whoever asked for this link has not
            // authenticated as anybody, and recording the account holder as the
            // actor would misattribute a request they may not have made. The
            // account is the ENTITY, which is what entity_id carries.
            detail: 'Reset link issued for ' . $staff->username . ' (otrs_v2)',
        );

        try {
            EmailLog::send(
                (string) $staff->email,
                new StaffPasswordResetLink(
                    name: $staff->displayName(),
                    resetUrl: route('password.reset', ['token' => $rawToken]),
                ),
                name: $staff->displayName(),
            );
        } catch (\Throwable $e) {
            // Logged, not surfaced: telling the requester that delivery failed
            // for THIS address would confirm the address exists. The token is
            // left in place — it expires on its own, and the requester can ask
            // again. Never log the exception's context, which may carry the
            // recipient address; the message alone is enough to diagnose SMTP.
            Log::error('[password-reset] could not send reset link', [
                'user_id' => $staff->id,
                'error'   => $e->getMessage(),
            ]);
        }
    }
}
