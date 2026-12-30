# OTRS v2 — rebuilt Training Registration & Document Management

Ground-up rebuild of CSC NCR's OTRS on a VILT stack. The legacy plain-PHP app in `../`
stays live and untouched while this is built.

## Installed stack

| Layer    | Version                                                                                      |
| -------- | -------------------------------------------------------------------------------------------- |
| Laravel  | 13.49.0 (`laravel/framework ^13.17`)                                                         |
| Inertia  | 3.x (`inertiajs/inertia-laravel ^3.0`, `@inertiajs/vue3 ^3.0.0`)                             |
| Vue      | 3.5.13                                                                                       |
| Tailwind | 4.1 (`@tailwindcss/vite`, no `tailwind.config.js` — config lives in `resources/css/app.css`) |
| UI       | **shadcn-vue** (`components.json`, style `new-york`, base `neutral`) on `reka-ui ^2.9.8`     |
| Auth     | `laravel/fortify ^1.45` — login, register, password reset, 2FA, passkeys                     |
| Routing  | `laravel/wayfinder` — typed route helpers generated for the frontend                         |
| Build    | `vite-plus` 8.3 (`@voidzero-dev/vite-plus-core`)                                             |
| Database | MariaDB 12.3.4 — `$DB_DATABASE`, shared with the legacy app (see below)                      |

Scaffolded from `laravel/vue-starter-kit` **main branch**, not the Packagist tag. The published
tag `v1.0.2` is badly stale (Tailwind 3, `radix-vue` 1.x, Inertia 2.0-beta, Vite 6); Laravel
distributes its starter kits via `main`, which is what `laravel new` downloads.

## UI convention — shadcn only, strictly

**Every piece of UI uses a shadcn component. No hand-rolled widgets and no ad-hoc Tailwind
one-offs where a shadcn primitive exists.** If something is missing, add it with the CLI rather
than writing it by hand:

```sh
./dev.sh npm exec -- shadcn-vue@latest add <component>
```

A note on naming: shadcn/ui proper is React-only. On Vue/Inertia the maintained port is
**shadcn-vue** — identical components, the same `new-york` style and the same CLI, built on
`reka-ui` primitives instead of Radix. That is what is installed, and "shadcn" below means
shadcn-vue. Moving to literal shadcn/ui would mean swapping Vue for React in the stack.

33 components are installed in `resources/js/components/ui/`:

`alert`, `alert-dialog`, `avatar`, `badge`, `breadcrumb`, `button`, `calendar`, `card`,
`checkbox`, `collapsible`, `command`, `dialog`, `dropdown-menu`, `form`, `input`, `input-otp`,
`label`, `native-select`, `navigation-menu`, `pagination`, `popover`, `select`, `separator`,
`sheet`, `sidebar`, `skeleton`, `sonner`, `spinner`, `switch`, `table`, `tabs`, `textarea`,
`tooltip`

These map onto the legacy Bootstrap UI directly: `table` + `pagination` for the participant
lists, `tabs` for the documents status-tab row, `dialog`/`alert-dialog` for the modals,
`popover` + `calendar` for Date Issued, `sonner` for the toasts, and `select` for the closed
dropdowns (`document_type`, submitter divisions, field-office locations).

### The look, and the pieces pages share

One palette built on the seal blue (`resources/css/app.css`), Poppins throughout, light and dark.
Use the colour names (`primary`, `late`, `ok`, `promise`, `success`, `warning`), never a hex value
in a page. `sun` (flag yellow) is only for the one main action on a blue area.

| Piece                                        | For                                                                                         |
| -------------------------------------------- | ------------------------------------------------------------------------------------------- |
| `PageHeader`                                 | A page's only h1, one line on what it is for, its buttons and its way back                  |
| `TrainingHeader`                             | The top of every staff page about one training, with its tabs. Fed by `Training::heading()` |
| `PaymentPanel`                               | Receipt and payment details, beside the participant list and on the record                  |
| `DateTile`, `SunRays`                        | A training's dates as a calendar icon, and the seal's sun behind a blue area                |
| `public/Schedule`, `public/TrainingRegister` | The open trainings, on the website and in My Trainings                                      |
| `public/VerifyResult`                        | Every answer to a scanned QR code                                                           |

A staff page's outermost element is `<div class="grow space-y-6 p-4 sm:p-6">`.

### Known CLI gotcha — check this after every `add`

`shadcn-vue add` writes `import { cn } from "cn"`, a bare specifier that does not resolve in this
project; the real helper is `@/lib/utils`. It broke 65 files on the first run here. After every
`add`, repair and rebuild:

```sh
grep -rl 'from "cn"' resources/js | xargs -r sed -i 's|from "cn"|from "@/lib/utils"|g'
./dev.sh build   # confirm it still compiles
```

Also avoid `--overwrite` unless you mean it: it silently replaces starter-kit components with
upstream ones. The single run here upgraded `button`, `label` and `dialog/*` —
`focus-visible:ring-[3px]` became `ring-3` (equivalent in Tailwind 4) and `xs`/`icon-xs` size
variants were added. Those were kept, since newer upstream shadcn is consistent with this
convention, but the overwrite was not intended.

## Document module — what is ported

Create, edit, the lifecycle transitions and QR generation are all ported and live.
What remains legacy-only still runs in the `admin/hrd/` tree against the same tables,
so a document created there appears here immediately and vice versa. That overlap
is the point of the strangler-fig approach, and it is also why the rules in
`app/Services/DocumentService.php` must stay identical to the legacy
`../DocumentService.php` for as long as both are serving.

| Piece                                        | File                                                                 | State       |
| -------------------------------------------- | -------------------------------------------------------------------- | ----------- |
| Document model                               | `app/Models/HrdDocument.php`                                         | done        |
| Audit log model                              | `app/Models/HrdDocumentAuditLog.php`                                 | done        |
| Shared rules                                 | `app/Services/DocumentService.php`                                   | done        |
| HRD repository list                          | `documents/Index.vue` + `DocumentController@index`                   | done        |
| HRD details + audit trail                    | `documents/Show.vue` + `DocumentController@show`                     | done        |
| Public verification                          | `verify/Show.vue`, `verify/NotFound.vue`, `VerificationController`   | done        |
| Create / edit                                | `documents/Form.vue` + `DocumentController@create,store,edit,update` | done        |
| Lifecycle transitions                        | `DocumentLifecycleController`                                        | done        |
| QR generation                                | `app/Services/QrCodeService.php`                                     | done        |
| Soft delete (DRAFT only)                     | `DocumentLifecycleController@destroy`                                | done        |
| QR regeneration (token rotation)             | `DocumentController@regenerateQr`                                    | done        |
| File download (HRD only)                     | `DocumentController@file`                                            | done        |
| File upload / removal by HRD                 | —                                                                    | legacy only |
| External submission intake (`dokumento.php`) | —                                                                    | legacy only |
| Duplicate-from-existing                      | —                                                                    | legacy only |

### Things that must not be "tidied"

- **`findByToken()` is the only public lookup path.** It resolves a hashed
  256-bit token and nothing else — never an id, never a `document_code`. Adding
  a convenience lookup by code to the public controller would create an
  enumeration path into other people's documents.
- **ARCHIVED and REVOKED both resolve publicly; DRAFT does not.** Archived is a
  genuine past record and should stay confirmable. Revoked returns 200 with an
  explicit notice rather than 404, because a 404 would make revocation
  indistinguishable from a token that never existed — the exact ambiguity
  someone presenting a revoked document benefits from. DRAFT returns the same
  not-found page as an unknown token, deliberately worded so the two cannot be
  told apart.
- **The public projection is an explicit allowlist** (`presentPublic()`). Never
  `->toArray()` a document into an Inertia prop: `remarks`, `created_by`,
  `updated_by`, `file_path` and the audit log are all HRD-only.
- **Series floors.** `SEQUENCE_FLOORS` starts the 2026 Regional Office Order
  series at 431 and the CSC NCR Memo series at 487, because the office's paper
  logbook had already reached 430 and 486. Resetting these to 1 would reissue
  numbers that exist on paper. Floors apply to auto-assignment only — a
  manually-typed number is never floored, since the reason to type one is
  usually to backfill below the floor.
- **The audit log is append-only.** Nothing here may ever expose an update or
  delete path for it. A verification trail that can be edited afterward answers
  no question worth asking.
- **Per-tab counts on the index are computed client-side** from each row's
  `effective_status`, not from `systemStats()`. Those DB-side counts group by
  the raw stored `status` column and would disagree the moment a status is
  computed rather than stored — showing a count that does not match the rows
  the tab reveals.

### Tests

- `tests/Feature/DocumentVerificationTest.php` — 19 tests, the public verification
  rules above.
- `tests/Feature/DocumentWriteTest.php` — 26 tests, creation, editing, lifecycle
  transitions, soft delete and QR output.

Run the suite with **`php vendor/bin/phpunit`**, not `php artisan test`: the
artisan wrapper spawns PHPUnit through Symfony `Process`, which needs `proc_open`
and dies on this host.

Read the summary carefully — PHPUnit reports **errors separately from failures**,
so a run with `failed=0` can still be broken. Check both counts.

**`DocumentWriteTest::setUp()` redirects `otrs.qr.output_dir` into
`storage/framework/testing`.** QrCodeService writes real `.svg` files, and its
configured destination is the LIVE `document_qr/` shared with the legacy app.
Any new test that creates a document must do the same, or the suite will litter
the production QR directory.

`hrd_documents` and `hrd_document_audit_log` are not created by any Laravel
migration, so the test builds their shape in the in-memory SQLite database that
`phpunit.xml` pins tests to. **That pin is load-bearing** — `RefreshDatabase`
against the real connection would drop the production schema. Never point the
test database at MySQL.

`phpunit.xml` also pins `APP_URL` to a bare `http://localhost`. The real
`APP_URL` carries the `/otrs_v2/public` path prefix, which under test becomes
part of every request path and makes every route 404.

### Known gaps in the ported screens

- The QR image on the details page is loaded from the legacy site
  (`config('otrs.legacy_base_url')`), since `document_qr/` holds 500+ SVGs that
  the legacy endpoints still regenerate in place. Remove that config once QR
  generation is ported.
- The attached file is shown by name and size but is not downloadable here;
  `serve_document_file.php` on the legacy side remains the only read path.
- The index loads every document in one payload and filters client-side, which
  is what the legacy screen does and what makes the live per-tab counts possible.
  Sound at ~566 rows, not at 50,000 — move filtering server-side when that
  changes.

## Scope and build order

1. **Document Management & Authenticity Verification** — first. Newest and most self-contained
   part of the legacy app: no FK or query dependency on trainings/participants, an existing
   service seam (`../DocumentService.php`), ~6 admin files plus one public page. Porting it first
   prices the real per-module cost before committing to the large files.
2. **Training Registration** — participants, trainings, payments, certificates. The bulk:
   `../admin/hrd/participants.php` (1,433 lines), `../admin/participants.php` (1,390),
   `../index.php` (1,519), each mixing HTML + Bootstrap + inline jQuery + SQL in one file.

## Running it

Node is **not on `PATH`** by default, and the Rust-based `vite-plus` build **must** have its
thread pools capped or it dies on this host. Use the wrapper, which sets both:

```sh
./dev.sh build      # production build
./dev.sh dev        # vite dev server
./dev.sh npm <...>  # any npm command with PATH + thread caps applied
```

Current dev URL: <https://cscncrotrs.com/otrs_v2/public/>

### Why the thread caps

`nproc` reports 48 cores, so `vite-plus` spawns ~48 tokio workers and trips CloudLinux's LVE
process cap — it panics with `OS can't spawn worker thread: Resource temporarily unavailable
(os error 11)`. The limit is enforced in-kernel and is **not** visible via `ulimit -u` (which
reports 1028010). `TOKIO_WORKER_THREADS=2 RAYON_NUM_THREADS=2 UV_THREADPOOL_SIZE=2` fixes it;
the build then completes in ~5s.

## Addresses

- Staff pages are under `/admin`, participants' under `/participant/my-trainings`. Participants log in at
  `/participant/login`, staff at `/login`. The public pages, `/verify`, `/scan`, `/evaluate` and
  `/check-in` have no prefix either.
- `MovedAddressController` sends the earlier addresses (`/dashboard`, `/my-trainings`) to the new ones.
  Emails already sent use them, so keep it.
- The root `.htaccess` serves a file of `otrs_v1/admin/` before a page here. That is why the list of
  all participants is `/admin/all-participants`: the old OTRS has `admin/participants.php`.

## Layout and web exposure

This directory is the **Laravel application root**, and it sits inside the document root, so its
files are nominally URL-addressable. Two `.htaccess` files contain that:

- `./.htaccess` — denies the entire subtree (`.env`, `vendor/`, `storage/`, `app/`, `config/`).
- `./public/.htaccess` — Laravel's front controller, plus a `Require all granted` block that
  re-grants this one directory. A child `.htaccess` overrides a parent's denial, so the tree
  fails closed if `public/`'s rules are ever lost. **Do not remove either block.**

Verified over HTTP on 2026-12-22:

| URL                                       | Expected | Actual |
| ----------------------------------------- | -------- | ------ |
| `/otrs_v2/public/`, `/login`, `/register` | served   | 200    |
| `/otrs_v2/.env`                           | denied   | 403    |
| `/otrs_v2/vendor/autoload.php`            | denied   | 403    |
| `/otrs_v2/composer.json`                  | denied   | 403    |
| `/otrs_v2/storage/logs`                   | denied   | 403    |

Re-run that check after any `.htaccess` change.

**Before production cutover**, move this to a vhost/subdomain whose DocumentRoot is
`otrs_v2/public` directly. That drops `/public/` from URLs and takes the app root back out of the
web root, demoting these `.htaccess` rules from sole protection to a safety net. Also set
`APP_ENV=production` and `APP_DEBUG=false` (currently `local`/`true`).

## Git

**This is its own repository — it is not part of `../`.** `../.gitignore` excludes `/otrs_v2/`,
deliberately. The legacy repo's commits `ab05660` and `077ea8b` contain 3,591 participant
proof-of-payment scans; those blobs are still reachable in its history and are contained only
because it has no remote. This rebuild needs a remote (CI, collaborators), so it must start clean
rather than inherit that history.

Do not `git add` this directory from the parent repo, and do not add a remote to the parent repo
until its history is purged (`git filter-repo --path admin/hrd/outputs --invert-paths`).

## Database — MySQL, shared with the legacy app

`DB_CONNECTION=mysql` against **`$DB_DATABASE`** (MariaDB 12.3.4), the same database the
legacy app uses. This is deliberate, and it is also the only option available: this MySQL user
can see exactly one database and cannot `CREATE DATABASE` — a second one would have to be created
in hPanel.

Sharing it is what makes a strangler-fig port possible: the Document module can read the real
`hrd_documents` (506 rows) and `hrd_document_audit_log` (2,129 rows) while the legacy UI still
serves them.

**The division of ownership is strict:**

- **Laravel owns only its own framework tables.** All nine are collision-free against the legacy
  schema, verified before migrating: `users`, `password_reset_tokens`, `sessions`, `cache`,
  `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `passkeys`. Note Laravel's
  `password_reset_tokens` is a different table from the legacy `password_resets` — both coexist.
- **The 15 legacy tables are read/write but never migrated.** Map them with explicit
  `protected $table`, and set `$timestamps = false` where they have no `created_at`/`updated_at`.
  Never generate a migration that alters one; schema changes to legacy tables still go through
  `../migrations/*.sql` until that module is fully ported and the legacy code deleted.

Legacy tables and row counts at cutover planning time: `participants` (21,009), `audit_log`
(2,425), `hrd_document_audit_log` (2,129), `trainings` (90), `otrs_list_trainings` (75),
`collecting_officer` (27), `users_cscncr` (25), `hrd_documents` (506), `rate_limits` (42),
`system_settings` (4), `exclusive_registrations` (4), plus empty `agencies`, `hrd_calendar`,
`otrs_visitor_count`, `password_resets`.

### Before running migrations

A full safety dump is taken to `../../secure_storage/db_backups/pre-otrsv2-migrate_*.sql`
(`0600`, outside the web root) before any schema write. Take a fresh one before each one:

```sh
printf "[client]
user=USER
password=\"PASS\"
host=localhost
" > ~/.my.cnf.tmp && chmod 600 ~/.my.cnf.tmp
mysqldump --defaults-file=~/.my.cnf.tmp --single-transaction --quick --routines --triggers \
  --default-character-set=utf8mb4 "$DB_DATABASE" > ../../secure_storage/db_backups/pre-change_$(date +%F_%H%M%S).sql
rm -f ~/.my.cnf.tmp
```

Credentials live in `../.env` (legacy keys `DB_NAME`/`DB_USER`/`DB_PASS`). `mysql`/`mysqldump`
need a defaults-file — inline `-p` and `MYSQL_PWD` both fail auth on this host.

Always `php artisan migrate --pretend` first and confirm the table list against the legacy
schema. Be aware `--pretend` itself creates the (empty) `migrations` repository table.

### Session and cache drivers

`SESSION_DRIVER=file` and `CACHE_STORE=file`, **not** the starter kit's `database` default.

This started as a workaround — switching to MySQL before the framework tables existed took the
app down with `SQLSTATE[42S02] ... Table '<database>.sessions' doesn't exist` — but it is
now a deliberate choice. The `sessions` and `cache` tables do exist (migration batch 1), so
switching back is a one-line `.env` change at any time. File drivers are kept because this
database also serves the live legacy site, and `database` sessions add a read plus a write to it
on every single request. Revisit if the app ever runs on more than one host.

## Host constraints that shape the build

- **`proc_open`, `exec`, `shell_exec`, `passthru`, `popen` are in `disable_functions`** (PHP only
  — the shell is unrestricted, so `php artisan` and `npm run build` are fine). Composer works by
  falling back to the PHP zip extension; it **cannot run post-install scripts**, so use
  `composer install --no-scripts` and run `php artisan` steps directly. Also rules out anything
  using Symfony `Process` at runtime: `artisan serve`, Pail, Dusk, Horizon.
- **No GD and no Imagick.** The legacy QR pipeline renders SVG rather than PNG specifically
  because of this (`../QrCodeService.php`) — carry that constraint forward.
- **No crontab configured** and no process supervisor. `QUEUE_CONNECTION=sync` for now; anything
  queued later needs an hPanel cron hitting `artisan schedule:run` / `queue:work --once`.
- Shared hosting: no root, no systemd, no Redis assumed.

## Certificates

Five formats, drawn by `App\Support\CertificatePdf` from the certificate's own row. Design and
reasons: `docs/superpowers/specs/2026-12-26-certificates-design.md`.

- **Two new tables**, `issued_certificates` and `certificate_batches`. Run the migration before
  or with the code: `/verify/{token}` and the participants' pages read them.
- **Only HRD issues.** Field offices view and download those of their own participants.
- **Held until Paid.** A promissory note does not count. A Certificate of Appearance and a
  training with no fee are not held. `CertificateService::heldForPayment()` is the rule.
- **Nothing is issued until** `.env` has `CERTIFICATE_BACKGROUND` (the path of the artwork, a
  JPEG outside the web root) and `CERTIFICATE_OFFICE_ADDRESS`, and HRD has saved the
  signatory's name under Certificate Signatories. Online trainings need the signature too.
- **Two signatories.** The Regional Director signs a Completion; the Chief Human Resource
  Specialist signs a Certification and an Appearance. `CertificateType::signers()` is the rule.
- **This repository is public. Never commit the artwork, a signature, or a sample that shows
  either.** Whoever has both can forge a certificate.
- `participants.cert_file` still names the newest certificate that proves completion. Files
  issued in the earlier format stay where they are and still open.
- Needs PHP's `zip` extension for Download ZIP.

## Emails

- **Every email goes through `EmailLog::send()`**, never `Mail::to()` directly, or it is missing
  from the Email log. Design: `docs/superpowers/specs/2026-12-26-email-templates-design.md`.
- **Two new tables**, `email_templates` and `email_logs`. Run the migration before the code goes
  live: the participant list reads `email_templates`.
- The original wording is in `resources/email-templates/`. A row in `email_templates` replaces it.
- Fill-ins such as `{first_name}` are defined in `App\Support\EmailFillIns`.

## Training outputs

- HRD switches collecting on for each training, on its Outputs tab. Design:
  `docs/superpowers/specs/2026-12-26-training-outputs-design.md`.
- **Two new tables**, `output_trainings` and `training_outputs`. Run the migration before the code
  goes live: every training page reads `output_trainings`.
- `participants.dayN_file` says which file is current; a decision in `training_outputs` counts only
  for that exact file and training. `dayN_status` is attendance, not the review.
- Uploads are up to 10 MB: `upload_max_filesize` and `post_max_size` must allow it.

## Payments, withdrawals and the activity log

Design and reasons: `docs/superpowers/specs/2026-12-26-small-additions-design.md`.

- **One new table**, `withdrawal_requests`. Run the migration before the code goes live, or every
  participant page fails.
- **A slot is given back once.** Approving a withdrawal returns it and sets `slot_returned`. Deleting or
  transferring that person skips it, and making them Paid, Pending or Promissory Note takes one again.
  The old OTRS does not know the table: deleting a withdrawn person there returns the slot twice.
- `ParticipantUpdate::sendLater()` emails after the page has answered. Changing to Paid sends one email;
  a training that is over, or a record with no address, sends none.
- **PRIME-HRM counts at 80%** (`Training::amountDue()`) in Collections and on Home. The old report counts
  the full fee, so the two totals differ by the amount the page states.
- The activity log reads `audit_log` and never writes to it. Personal fields show only that they changed.
- `SecurityHeaders` runs on every response. There is no content security policy yet: it needs a trial on
  the live site first.

## Data that must not move into this tree

Participant proof-of-payment scans, training outputs, certificates and document attachments live
outside the web root in `../../secure_storage/` (4.2 GB) and are read only through authenticated
PHP endpoints. In Laravel they become a `local` disk rooted at that same path — the bytes stay
where they are.

## QR generation — verified equivalence with the legacy renderer

`app/Services/QrCodeService.php` writes into the SAME `document_qr/` directory
as the legacy renderer, under the same filenames, using the legacy phpqrcode
library and seal image (see `config/otrs.php`). Both must therefore agree.

They were checked and they do — but **not** byte-for-byte end-to-end, and that is
expected, not a defect. phpqrcode is configured with
`QR_FIND_FROM_RANDOM = 2`, so it samples two of the eight mask patterns at random
and picks the better one. Output is therefore **non-deterministic by design**: the
legacy renderer produces a different file on every run for the same input. All
eight masks are valid, equally scannable encodings of the same data.

What was actually verified:

- `buildSvgFromMatrix()` on a fixed matrix — **byte-identical**, same SHA-256, in
  both implementations. This is the part this port owns.
- Identical geometry end-to-end: both emit `viewBox="0 0 488 488"` for the same
  URL, i.e. the same QR version, module count and quiet zone.
- Dark-module counts within one of each other, as mask choice predicts.

If you ever need to compare them again, compare `buildSvgFromMatrix()` on a fixed
matrix. Comparing `generate()` or `buildSvg()` output will always differ and tells
you nothing.

## CSRF

Every mutating route is CSRF-protected by the framework, with no per-endpoint
work. Unauthenticated POST/PUT/DELETE to the document routes returns **419**.

This closes by default the gap the legacy app documents as deliberately deferred:
most `admin/` and `admin/hrd/` endpoints never call `Security::validateCsrf()`,
because retrofitting it there needs a coordinated server-plus-client change per
endpoint. Nothing needs retrofitting here — but equally, do not disable it for a
"simpler" AJAX call.

## Staff tools

Design and reasons: `docs/superpowers/specs/2026-12-26-staff-tools-design.md`.

- **Run the migration before the code goes live**: a participant's page reads `supervisory_documents`.
- **After each update, on the server:** `php artisan otrs:check`. It says what to fix and exits with
  an error, so a script can stop on it. It prints no secret.
- **Reminders** are a button on Home. "Already reminded" is read from the audit log, so clearing
  that table would let people be reminded twice.
- **Undo** lasts 30 seconds and goes through `ParticipantService::recordPayment()` for payments.
- **Reports** take their revenue from `CollectionsReportController`, so both always agree.
- **Supervisory courses** are marked by name. Below Salary Grade 15 is refused, 15 to 17 attach
  a document, 18 and up do not. Change that with `SUPERVISORY_MINIMUM_GRADE` and
  `SUPERVISORY_ASSUMED_GRADE` in `.env`; empty both to switch it off. The old OTRS does not apply this rule.

### Restoring a backup

```sh
php artisan otrs:restore                                # list the backups
php artisan otrs:restore <name> --database=<empty one>  # practise; the live database is not touched
php artisan otrs:restore <name>                         # replace the live database
```

The last one asks for the database's name to be typed, closes this site, and saves the database as
it is now. The site stays closed until `php artisan up`: run `migrate` and `otrs:check` first.
**Block the old OTRS at the web server yourself before you start.** The Maintenance page is not
enough: its switch is in the database being replaced, so the old site reopens half way. A backup holds the database only, not
uploaded files, certificates or QR images. Practising needs a second database that the same
database user can open; where the host does not allow one, use `scripts/verify-restore.php`.
