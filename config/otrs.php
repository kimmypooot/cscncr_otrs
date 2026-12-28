<?php

return [

    /*
    |---------------------------------------------------------------------
    | Legacy site base URL
    |---------------------------------------------------------------------
    |
    | While the rebuild runs alongside the legacy plain-PHP app, some assets
    | are still served by the old site rather than copied. The QR SVGs are the
    | case that matters: document_qr/ holds 500+ files whose names are stored
    | in hrd_documents.qr_path, and they are regenerated in place by the legacy
    | endpoints. Pointing at them keeps one copy authoritative instead of
    | leaving this app serving stale duplicates.
    |
    | Remove this once QR generation itself is ported and the files move.
    |
    */

    'legacy_base_url' => env('LEGACY_BASE_URL', 'https://cscncrotrs.com'),

    /*
    |---------------------------------------------------------------------
    | Shared legacy paths
    |---------------------------------------------------------------------
    |
    | The rebuild lives in a subdirectory of the legacy document root, so these
    | are all one level up.
    |
    | These are SHARED, not copied. Both apps write QR files into the same
    | document_qr/ directory under the same filenames, because hrd_documents
    | .qr_path is a single column read by both — a second copy in this app's
    | public/ would mean one of the two serves stale bytes after a regeneration.
    | For the same reason the QR encoder and seal image are the legacy ones:
    | two encoders would eventually render two different codes for the same
    | document.
    |
    | All three move here when the legacy Document module is finally deleted.
    |
    */

    'legacy_root' => dirname(base_path()),

    /*
    |--------------------------------------------------------------------------
    | External document submission
    |--------------------------------------------------------------------------
    |
    | A shared passphrase that lets another CSC division submit a document entry
    | without an HRD account. It is NOT a login — it only keeps the page out of
    | reach of anyone who does not have the code, which is handed out off-line.
    |
    | Defaults to an empty string so the module FAILS CLOSED: with no code
    | configured the page renders a "not currently open" notice and every
    | submission is refused. That is the correct posture for an unauthenticated
    | write endpoint — never open-by-default.
    |
    | Every submission is forced to DRAFT regardless, so even a leaked code
    | cannot put a verifiable record in front of the public; an HRD admin has to
    | review and activate it first.
    */
    'document_encode' => [
        'access_code' => env('DOCUMENT_ENCODE_ACCESS_CODE', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Secure storage
    |--------------------------------------------------------------------------
    |
    | Participant uploads, generated certificates, document attachments and
    | database dumps live OUTSIDE the web root, in a sibling of public_html.
    | The legacy app resolves these as __DIR__.'/../secure_storage/...' from
    | public_html; the paths below must resolve to the SAME directories, because
    | both applications read and write the same bytes.
    |
    | These are config keys rather than constants specifically so tests can
    | redirect them. The real hrd_outputs tree holds 4.2 GB of participants'
    | personal documents and nothing in a test run should be able to touch it.
    */
    'secure_storage' => [
        'root'         => env('OTRS_SECURE_STORAGE', dirname(dirname(base_path())) . '/secure_storage'),
        'outputs'      => 'hrd_outputs',
        'certificates' => 'certificates',
        'documents'    => 'hrd_documents',
        'backups'      => 'db_backups',
    ],

    // Photos HRD uploads for the landing page. Public, so served as plain files.
    'landing_photos' => public_path('site-photos'),

    // Sign-in codes a day for email addresses that have not registered. Keep it well under
    // the mailbox's own daily sending limit, which every other email shares.
    'new_codes_per_day' => env('OTRS_NEW_CODES_PER_DAY', 200),

    // Visits not yet added to the table. See SiteVisits.
    'visits_dir' => storage_path('app/private/visits'),

    'qr' => [
        // Output directory, and the path prefix stored in hrd_documents.qr_path.
        'output_dir'  => dirname(base_path()) . '/document_qr',
        'path_prefix' => '/document_qr/',

        // phpqrcode's pure encoder, loaded as a file, never over HTTP.
        'library' => base_path('third_party/phpqrcode/phpqrcode.php'),

        // Official seal, base64-embedded into each SVG so a downloaded file is
        // portable.
        'logo' => resource_path('images/cscncr-logo.png'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Certificates
    |--------------------------------------------------------------------------
    |
    | The artwork is a JPEG kept on the server, outside this repository, which is
    | public: a blank certificate anyone could download would make forging easy.
    | Nothing is issued until the artwork and the office address are set.
    */
    'certificates' => [
        'number_prefix'  => 'CSCNCR',
        'office_name'    => 'Civil Service Commission National Capital Region',
        'office_address' => env('CERTIFICATE_OFFICE_ADDRESS', ''),
        'background'     => env('CERTIFICATE_BACKGROUND', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Supervisory courses
    |--------------------------------------------------------------------------
    |
    | Below the first grade a registration is refused. From it up to, but not
    | including, the second, a supporting document is asked for. Confirmed
    | for NCR on 26 December 2026. Empty both in .env to switch the rule off.
    |
    */
    'supervisory' => [
        'minimum_grade' => env('SUPERVISORY_MINIMUM_GRADE', 15),
        'assumed_grade' => env('SUPERVISORY_ASSUMED_GRADE', 18),
    ],

];
