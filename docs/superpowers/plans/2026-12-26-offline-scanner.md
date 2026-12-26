# Offline attendance scanner: plan

**Goal:** record attendance at a venue without internet or a staff login.
**Spec:** `docs/superpowers/specs/2026-12-26-offline-scanner-design.md`
**New package:** `jsqr` 1.4.0 (iPhones have no QR reader for web pages). **New table:** `attendance_scanners`.

## Review focus

- Two offline phones scan the same person: one arrival, no error.
- A queue sent the next day lands on the day it was scanned.
- A link's phone posts a participant of another office or training: refused, the rest of the batch saved.
- The link is turned off while a phone still holds unsent scans: list deleted, scans kept.
- The phone is locked and the page reopened with no signal: it opens and still scans.

## Tasks

- [x] **1. Server.** `AttendanceService::mark(..., ?CarbonInterface $at, ?string $via): bool`; `AttendanceScanner` model and migration; `ScannerService::{issue, turnOff, visibleTo, grant, open, roster, sync}`; `ScannerController` (staff) and `ScanController` (phone); `routes/scanner.php`, the phone's three data routes without session or CSRF; camera allowed only on `scan.show`. Tests: `tests/Feature/OfflineScannerTest.php`.
- [x] **2. Phone.** `resources/js/scanner/{resolve,store,camera,station}.ts`, `public/scanner-sw.js`, `pages/scan/Station.vue`. Check: `scripts/scanner-check.ts` for the decisions; the rest in a browser with the network off.
- [x] **3. Staff.** `pages/scanners/Index.vue`; button on the training's Participants page; mention in Home's Record attendance.
- [x] **4. Checks.** Whole suite, format, lint, types, phpstan, build; phone, desktop and dark; offline reopen; pull request.
