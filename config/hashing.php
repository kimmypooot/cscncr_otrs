<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    |
    | PINNED TO BCRYPT, and not to be changed to argon2 without changing the
    | legacy app first.
    |
    | All 25 live rows in `users_cscncr` hold bcrypt hashes ($2y$, 60 chars),
    | written by the legacy app's password_hash($pw, PASSWORD_DEFAULT) and read
    | back by its password_verify(). Both applications authenticate the same
    | rows, so a hash this app writes must still verify over there. Switching
    | the driver would lock every member of staff out of the legacy admin the
    | first time they changed their password here — silently, and only for the
    | accounts that had changed.
    |
    | The password column is varchar(512), so length is not the constraint.
    | Interoperability is.
    |
    | Supported: "bcrypt", "argon", "argon2id"
    |
    */

    'driver' => 'bcrypt',

    /*
    |--------------------------------------------------------------------------
    | Rehash On Login
    |--------------------------------------------------------------------------
    |
    | DISABLED DELIBERATELY. Leaving this at its default of true made signing in
    | a WRITE to the legacy credentials table.
    |
    | Laravel's SessionGuard calls rehashPasswordIfRequired() after every
    | successful attempt, and EloquentUserProvider answers it with
    | $user->forceFill(['password' => ...])->save(). The legacy hashes were
    | written at bcrypt cost 10 (PHP's PASSWORD_DEFAULT), while this app's
    | hasher is configured for cost 12, so needsRehash() is true for every one
    | of the 25 accounts — meaning each successful login rewrote the row's
    | password hash. It verified fine in both applications afterwards, which is
    | exactly why nobody would have noticed, but it is still an unauthorised
    | write to a table whose only sanctioned write path is
    | App\Support\StaffPasswordService, and it bypassed the audit trail.
    |
    | PasswordChangeTest asserts that signing in leaves the stored hash byte for
    | byte unchanged. If that test ever fails, this setting has been reverted.
    |
    | The accounts are not left on a weaker hash than they would otherwise have:
    | cost 10 is what the legacy app writes today, and the next deliberate
    | password change through this app upgrades the row to the cost configured
    | below, with an audit entry to say so.
    |
    */

    'rehash_on_login' => false,

    /*
    |--------------------------------------------------------------------------
    | Bcrypt Options
    |--------------------------------------------------------------------------
    |
    | Cost 12 for newly-written hashes, above the legacy app's cost 10. Both
    | verify under either application's bcrypt, so raising it here is safe and
    | needs no coordination. phpunit.xml pins BCRYPT_ROUNDS=4 so the suite is
    | not spending its time on key derivation.
    |
    */

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => true,
        'limit' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Argon Options
    |--------------------------------------------------------------------------
    |
    | Present only because the framework reads these keys if the driver is ever
    | switched. It must not be — see the driver note above.
    |
    */

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => true,
    ],

];
