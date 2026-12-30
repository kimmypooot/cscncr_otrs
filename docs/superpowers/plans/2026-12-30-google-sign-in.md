# Continue with Google Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Participants can register and log in with Google, with no emailed code and no password.

**Architecture:** Socialite redirect flow in its own controller; the existing email session is the account. A
session flag `participant_google` satisfies the password requirement.

**Tech Stack:** Laravel 13, laravel/socialite, Inertia + Vue, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-30-google-sign-in-design.md`

## Global Constraints

- Email lower case, `ascii`, `max:64`; only Google-verified addresses.
- No migration. Staff login unchanged.
- Hidden button and 404 routes without `GOOGLE_CLIENT_ID`.

## Review Focus

- Visitor cancels at Google, or the state has expired: back to log in with a message, not a 500.
- Unverified or over-long address: refused.
- Google user with no password opens sections and agency requests: not sent to "set a password".
- Sign out, then another login in the same browser: flag does not carry over.
- Someone already logged in as A completes Google as B: session is B only.

---

### Task 1: Google sign-in

**Files:** create `app/Http/Controllers/GoogleSignInController.php`, `tests/Feature/GoogleSignInTest.php`;
modify `composer.json`, `config/services.php`, `.env.example`, `routes/web.php`,
`MyTrainingsController.php`, `MyAgencyRequestController.php`, `EndStaleParticipantSession.php`,
`ParticipantLogin.vue`, `Password.vue`.

**Interfaces:** routes `my-trainings.google` and `my-trainings.google.callback`;
`ParticipantProfile::needsPassword(string $email): bool` (no hash and no `participant_google`).

- [ ] `composer require laravel/socialite`
- [ ] Write the tests for the Review Focus lines and the new and existing participant paths; run, see them fail
- [ ] Implement; `php artisan test`, `npm run build`, `vendor/bin/pint --test`
- [ ] Commit
