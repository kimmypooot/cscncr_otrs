# Porting brief — read this before writing any code

You are porting one module of a legacy plain-PHP app (OTRS, CSC NCR's training
registration system) into this Laravel/Inertia/Vue app. The two run side by side
and **share one live MySQL database with real data in it**: 22,866 participant
records, 566 documents, 25 staff accounts. There is no staging copy.

Read `../CLAUDE.md` (the legacy repo's) for the legacy architecture. This file
covers the conventions of THIS app, which differ.

## Non-negotiables

1. **Never write to production data outside your own test rows.** Reads are
   fine. If you need fixtures, create them in tests against SQLite, not MySQL.
2. **Never set a training to `status = 'Active'`.** That column is the public
   publish gate — flipping it puts a programme on the live public catalogue.
3. **Never run `./dev.sh build` directly. Run `./build-locked.sh`.** The host has
   an in-kernel process cap that makes the Rust-based bundler panic with
   `the global thread pool has not been initialized: WouldBlock`. The lock
   serialises builds and retries the panic. Concurrent builds will fail.
4. **`php artisan test` does not work here** — `proc_open` is in
   `disable_functions`. Use `php vendor/bin/phpunit --filter=YourTest`.
5. **Do not edit files another agent owns.** See "File ownership" below.

## The database is not yours to reshape

- Legacy tables (`participants`, `trainings`, `users_cscncr`, `agencies`,
  `collecting_officer`, `otrs_list_trainings`) are **latin1_swedish_ci**, not
  utf8mb4. Strings headed for them must be folded — see
  `RegisterParticipantRequest::foldToLatin1()`.
- **The strict-mode trap.** The server's global `sql_mode` is NOT strict, but
  Laravel sets `strict => true` on its own session. Several NOT NULL columns
  have no DEFAULT. The legacy INSERT omits them and silently receives an
  implicit `''`; the same INSERT from Laravel dies with _"Field 'orno' doesn't
  have a default value"_. **Name every such column explicitly.** Do not fix this
  by disabling strict mode.
- Laravel does not migrate legacy tables. For tests, use
  `Tests\Concerns\CreatesLegacyTables`; add to it rather than redefining a table
  inline. `SchemaConformanceTest` checks those definitions against real MySQL
  and only runs when pointed at it:
  `DB_CONNECTION=mysql DB_DATABASE=<name> php vendor/bin/phpunit --filter=SchemaConformanceTest`
- Do not add a migration that alters a legacy table without saying so loudly.

## Use the shared services — do not reinvent them

| Need                             | Use                                         | Never                           |
| -------------------------------- | ------------------------------------------- | ------------------------------- |
| Files outside the web root       | `App\Services\SecureStorage`                | build a path by concatenation   |
| Audit trail                      | `App\Services\AuditLog`                     | write to `audit_log` directly   |
| Office / tenant codes            | `App\Support\Office`                        | trust a request's office string |
| Scoping participants             | `Participant::scopeVisibleTo($user)`        | query `participants` unscoped   |
| Formatting stored training dates | `RegistrationService::formatTrainingDate()` | invent a format                 |

**Every privileged action must be audited** via `AuditLog::record()` or
`recordChange()`. Outside the Document module it is the only thing that can
answer "who changed this, and what did it look like before?".

## Authorisation

- `users_cscncr` has 25 accounts. **All of them can sign in.** 24 are field
  offices (`role=user`), one is HRD (`role=admin`, `type=hrd`).
- HRD-only routes go behind the `hrd` middleware. It runs BEFORE route-model
  binding on purpose, so a field office cannot tell a real id (403) from a
  missing one (404).
- For anything per-record, a scoped list is NOT enough: re-check ownership in
  the service on every action, because a scoped list does not stop someone
  posting another office's id. See `ParticipantService::assertCanManage()`.
- Case matters: office codes are compared via `Office::normalize()`, and
  participant rows via `UPPER(TRIM(location))`. 84 rows store `HRep`, not
  `HREP`, and the legacy app only matches them because the column collation is
  case-insensitive. Do not depend on that.

## URLs: the subdirectory trap

This app is mounted at **`/otrs_v2/public`**, not at the domain root. A
hand-written `href="/login"` resolves to `https://cscncrotrs.com/login` — the
**legacy** site. That bug shipped once already and silently sent users to the
wrong application.

**Always use the generated Wayfinder helpers**, e.g.
`import { index as trainingsIndex } from '@/routes/trainings'`. They embed the
prefix. `NoHardCodedPathsTest` fails the build if a literal internal path
reappears.

Helpers are generated from `routes/web.php`, so register routes BEFORE writing
pages that import them, and rebuild after changing routes.

## Conventions

- Controllers return `Inertia::render('module/Page', [...])`.
- **Never ship a whole model to the browser.** `participants` has 52 columns of
  personal data. Present an explicit allowlist. There is a test that greps the
  roster response for home addresses and dietary needs.
- Validation lives in a FormRequest with closed vocabularies (`Rule::in`), and
  `max:` rules mirroring real column widths.
- Models are fully guarded (no `$fillable`); writes go through a service that
  names its columns. Tests use `forceCreate`.
- UI uses shadcn-vue components from `@/components/ui/*` and `@lucide/vue`
  icons. Match `resources/js/pages/participants/Index.vue` for list pages and
  `documents/Show.vue` for detail pages.
- Comments explain WHY, especially where behaviour looks odd but is load-bearing
  (a collation quirk, a legacy format, a guard that exists because of a past
  incident). Do not narrate what the code already says.

## Definition of done

1. Routes registered, with the right middleware.
2. A FormRequest per write, with closed vocabularies.
3. A service for writes, with authorisation and audit.
4. Vue pages using Wayfinder helpers and shadcn-vue.
5. **Tests**, including the authorisation boundary (a field office must get 403
   on another office's record, by every route).
6. `./build-locked.sh` green and `php vendor/bin/phpunit` green — the WHOLE
   suite, not just yours.
7. Report what you did NOT do, and anything you found that looks wrong.

## File ownership

Create your own files freely. These are **shared** — do not edit them; instead
report the change you need and the orchestrator will apply it:

- `routes/web.php` — except appending your own clearly-commented block
- `resources/js/components/AppSidebar.vue`
- `bootstrap/app.php`, `config/*.php`
- `tests/Concerns/*` — append only, never rewrite
- `.env`, `.gitignore`, `README.md`

Do not run `git commit`, `git add`, or any git command that writes.
