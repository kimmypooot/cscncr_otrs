<?php

use Laravel\Fortify\Features;

return [

    /*
    |--------------------------------------------------------------------------
    | Fortify Guard
    |--------------------------------------------------------------------------
    |
    | Here you may specify which authentication guard Fortify will use while
    | authenticating users. This value should correspond with one of your
    | guards that is already present in your "auth" configuration file.
    |
    */

    'guard' => 'web',

    /*
    |--------------------------------------------------------------------------
    | Fortify Password Broker
    |--------------------------------------------------------------------------
    |
    | Here you may specify which password broker Fortify can use when a user
    | is resetting their password. This configured value should match one
    | of your password brokers setup in your "auth" configuration file.
    |
    */

    'passwords' => 'users',

    /*
    |--------------------------------------------------------------------------
    | Username / Email
    |--------------------------------------------------------------------------
    |
    | This value defines which model attribute should be considered as your
    | application's "username" field. Typically, this might be the email
    | address of the users but you are free to change this value here.
    |
    | Out of the box, Fortify expects forgot password and reset password
    | requests to have a field named 'email'. If the application uses
    | another name for the field you may define it below as needed.
    |
    */

    'username' => 'username',

    'email' => 'email',

    /*
    |--------------------------------------------------------------------------
    | Lowercase Usernames
    |--------------------------------------------------------------------------
    |
    | This value defines whether usernames should be lowercased before saving
    | them in the database, as some database system string fields are case
    | sensitive. You may disable this for your application if necessary.
    |
    */

    'lowercase_usernames' => true,

    /*
    |--------------------------------------------------------------------------
    | Home Path
    |--------------------------------------------------------------------------
    |
    | Here you may configure the path where users will get redirected during
    | authentication or password reset when the operations are successful
    | and the user is authenticated. You are free to change this value.
    |
    */

    'home' => '/admin/dashboard',

    /*
    |--------------------------------------------------------------------------
    | Fortify Routes Prefix / Subdomain
    |--------------------------------------------------------------------------
    |
    | Here you may specify which prefix Fortify will assign to all the routes
    | that it registers with the application. If necessary, you may change
    | subdomain under which all of the Fortify routes will be available.
    |
    */

    'prefix' => '',

    'domain' => null,

    /*
    |--------------------------------------------------------------------------
    | Fortify Routes Middleware
    |--------------------------------------------------------------------------
    |
    | Here you may specify which middleware Fortify will assign to the routes
    | that it registers with the application. If necessary, you may change
    | these middleware but typically this provided default is preferred.
    |
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | By default, Fortify will throttle logins to five requests per minute for
    | every email and IP address combination. However, if you would like to
    | specify a custom rate limiter to call then you may specify it here.
    |
    */

    'limiters' => [
        'login' => 'login',
        /* @chisel-2fa */
        'two-factor' => 'two-factor',
        /* @end-chisel-2fa */
        /* @chisel-passkeys */
        'passkeys' => 'passkeys',
        /* @end-chisel-passkeys */
    ],

    /*
    |--------------------------------------------------------------------------
    | Register View Routes
    |--------------------------------------------------------------------------
    |
    | Here you may specify if the routes returning views should be disabled as
    | you may not need them when building your own application. This may be
    | especially true if you're writing a custom single-page application.
    |
    */

    'views' => true,

    /* @chisel-passkeys */
    /*
    |--------------------------------------------------------------------------
    | Passkeys
    |--------------------------------------------------------------------------
    |
    | These settings configure Fortify's passkey (WebAuthn) support.
    |
    */

    'passkeys' => [
        'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),
        'allowed_origins' => [config('app.url')],
        'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),
        'timeout' => 60000,
    ],
    /* @end-chisel-passkeys */

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    |
    | Some of the Fortify features are optional. You may disable the features
    | by removing them from this array. You're free to only remove some of
    | these features, or you can even remove all of these if you need to.
    |
    */

    'features' => [
        /*
     | Only password login is enabled.
     |
     | Accounts live in the legacy `users_cscncr` table (see App\Models\StaffUser).
     | otrs_v2 may now write a PASSWORD to that table and nothing else, so every
     | feature below is still commented out — each one either writes something
     | other than a password, or needs a column the table does not have:
     |
     |   registration            - staff accounts are provisioned by HRD, never
     |                             self-service. Leaving this on would let anyone
     |                             on the internet create a staff login.
     |   resetPasswords          - password reset IS now implemented, but not by
     |                             Fortify. See routes/passwords.php and
     |                             App\Http\Controllers\PasswordResetController.
     |                             Fortify's broker is keyed on the EMAIL column
     |                             (password_reset_tokens uses email as its
     |                             primary key) while staff are identified by
     |                             username, and its ResetUserPassword action
     |                             applies Password::default() — 8 characters —
     |                             where the legacy policy is 12 and also rejects
     |                             the username and an obvious-passwords list.
     |                             Turning this on would register a SECOND,
     |                             weaker reset path at the same URLs.
     |   emailVerification       - no email_verified_at column.
     |   twoFactorAuthentication - no two_factor_* columns.
     |   passkeys                - needs a related table keyed to the users table.
     |
     | Re-enabling any of these means porting the legacy password policy
     | (App\Rules\StaffPasswordPolicy) and the AuditLog entry with it, not just
     | uncommenting a line.
     |
     | Note also config/hashing.php: 'rehash_on_login' is false there because
     | leaving it on made a successful LOGIN a write to this table.
     */

        /* @chisel-registration */
        // Features::registration(),
        /* @end-chisel-registration */
        // Features::resetPasswords(),
        /* @chisel-email-verification */
        // Features::emailVerification(),
        /* @end-chisel-email-verification */
        /* @chisel-2fa */
        // Features::twoFactorAuthentication([
        // 'confirm' => true,
        // 'confirmPassword' => true,
        // // 'window' => 0
        // ]),
        /* @end-chisel-2fa */
        /* @chisel-passkeys */
        // Features::passkeys([
        // 'confirmPassword' => true,
        // ]),
        /* @end-chisel-passkeys */
    ],

];
