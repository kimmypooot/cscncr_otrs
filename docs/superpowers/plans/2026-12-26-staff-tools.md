# Staff Tools Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Search, reminders, undo, reports, restore and check commands, and supervisory courses for OTRS staff.

**Architecture:** Each tool is its own controller or command plus a small service, touching shared files as little as possible because two other branches are open.

**Tech Stack:** Laravel 13, Inertia 3, Vue 3, shadcn-vue, Tailwind 4, Wayfinder, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-12-26-staff-tools-design.md`

## Global Constraints

- No new packages. No change to existing tables. shadcn components only. URLs from Wayfinder.
- Every participant query for a signed-in user goes through `visibleTo()`.
- `proc_open` and `exec` are blocked on the live server. Nothing is queued.
- Dates are Manila dates. Privileged actions go to `AuditLog`.
- The repository is public: no real data, credentials or artwork.

## Review Focus

- A full name typed in either order ("juan santos", "santos juan") finds the person.
- A reminder pressed twice emails nobody twice; a late payer is still picked up.
- Undo after a colleague edited the same record is refused and changes nothing.
- A cut-off backup file, or a mistyped database name, is refused before anything is dropped.
- Two runs of one course keep their own figures in Reports.

Each task: failing test, run it, build, run it, commit.

### Task 1: Search
**Files:** `app/Http/Controllers/SearchController.php`, `resources/js/pages/Search.vue`, `AppSidebarHeader.vue`, `routes/web.php`, `tests/Feature/SearchTest.php`
**Produces:** `GET /search?q=` named `search`; props `q`, `trainings[]`, `participants[]`; 20 and 50 at most.
- [ ] Tests: either name order; other office hidden; under 2 characters returns nothing; anonymous goes to login.

### Task 2: Reminders
**Files:** `app/Services/ReminderService.php`, `app/Mail/TrainingReminder.php`, `resources/views/mail/training-reminder.blade.php`, `app/Http/Controllers/TrainingReminderController.php`, `DashboardController`, `Dashboard.vue`, `tests/Feature/TrainingReminderTest.php`
**Produces:** `due(StaffUser): Collection` of `{id, name, dates, waiting, reminded}`; `send(Training, StaffUser): array{sent:int, failed:list<string>, left:int}`; `POST trainings/{training}/remind` named `trainings.remind`; audit action `TRAINING_REMINDER_SENT` with `after.sent` ids, which is also how "already reminded" is known.
- [ ] Tests: who is emailed; second press sends none; Friday covers Monday; other office untouched; wrong day refused; cancelled training absent.

### Task 3: Undo
**Files:** `app/Services/UndoService.php`, `app/Http/Controllers/UndoController.php`, `ParticipantController`, `ParticipantBulkController`, `flashToast.ts`, `types/ui.ts`, `tests/Feature/UndoTest.php`
**Produces:** `offer(StaffUser, string $label, array $before, array $after): ?string` where `$before` is `[id => [column => value]]`; `apply(string $token, StaffUser): int`; `POST undo` named `undo`; toast gains `undo: token`.
- [ ] Tests: payment and bulk restored; 31 seconds refused; other account refused; changed since refused; second use refused; issued certificate refused.

### Task 4: Restore and check
**Files:** `app/Services/DatabaseRestoreService.php`, `app/Console/Commands/RestoreCommand.php`, `app/Console/Commands/CheckCommand.php`, `DatabaseBackupService::create(string $actor, ?string $keep = null)`, `tests/Feature/RestoreTest.php`, `tests/Feature/CheckCommandTest.php`
**Produces:** `otrs:restore {file} {--database=} {--skip-backup}`, `otrs:check`.
- [ ] Tests: cut-off file, unknown file, wrong typed name, non-empty practice database refused. Real round trip on a scratch local MariaDB with quotes, NULLs, line breaks and semicolons.

### Task 5: Supervisory courses
**Files:** migration `2026_12_26_000003_create_supervisory_tables.php`, `app/Support/SupervisoryRule.php`, `app/Services/SupervisoryService.php`, `app/Http/Controllers/SupervisoryController.php`, `resources/js/pages/supervisory/Index.vue`, training form, registration form, participant page, `config/otrs.php`, `tests/Feature/SupervisoryTest.php`
**Produces:** tables `supervisory_trainings(training_id)` and `supervisory_documents(participant_id, file_path)`; `SupervisoryRule::refuses(string $grade): bool`, `needsDocument(string $grade): bool`; env `SUPERVISORY_MINIMUM_GRADE`, `SUPERVISORY_ASSUMED_GRADE`; page `supervisory-courses`.
- [ ] Tests: rule off by default; below, between, at and above; N/A; unmarked training; document stored and only its office can open it; attendance list counts attended only.

### Task 6: Reports
**Files:** `app/Services/PeriodReport.php`, `app/Http/Controllers/ReportController.php`, `resources/js/pages/reports/Index.vue`, Collections rows moved to `app/Services/CollectionsReport.php`, `routes/hrd-office.php`, `tests/Feature/PeriodReportTest.php`
**Produces:** `GET reports`, `GET reports/export` with `period=month|quarter|year`, `year`, `number`.
- [ ] Tests: revenue equals Collections; quarter edges; one person counted once; two runs kept apart; blank pillar; HRD only; export matches and is safe in Excel.

### Task 7: Finish
- [ ] README, menu, full tests, PHPStan, Pint, types, build, look at each page in a browser.
