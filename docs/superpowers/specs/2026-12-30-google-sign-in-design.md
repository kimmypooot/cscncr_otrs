# Continue with Google (participants)

## Why

Registration surges exhaust the Gmail sending limit, mostly on sign-in codes. Most participants use Gmail, so
Google can prove the address is theirs without an email.

## Goals

- "Continue with Google" on the participant log in and register pages.
- New participant: Google, then the profile form, then the training they were registering for.
- Existing participant with the same email: straight into the same account.

## Not doing

- Staff login is unchanged. Email code and password stay.
- No prefilling of names from Google, no account-linking screen, no stored Google tokens or ids.
- The registration confirmation email stays.

## Rules

- The account is still the email address (lower case, ASCII, 64 characters at most).
- Only addresses Google reports as verified are accepted.
- A Google user needs no password. They may set one later.
- The button is hidden, and the routes answer 404, until the Google keys are in `.env`.

## Approaches

1. **Laravel Socialite, redirect flow (chosen).** Official package, standard server-side check.
2. Google Identity Services JavaScript button. Needs our own token verification and third-party script.

## How

- `GET participant/my-trainings/google` and `.../google/callback`.
- A session flag `participant_google` stands in for the password where a page requires one. No migration.
- Keys: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`. Callback path `/participant/my-trainings/google/callback`.

## Known limit

Google refuses sign-in inside in-app browsers (Messenger, Facebook). Those users use the email way.
