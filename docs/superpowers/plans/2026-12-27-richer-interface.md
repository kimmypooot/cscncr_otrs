# Richer Interface Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give every page a helpful empty state, a visible sign of waiting, and small calm effects.

**Architecture:** Build each piece once (`Button` loading, `EmptyState`, `ListBody`, CSS utilities), then swap it into the pages. The server changes only for error pages.

**Tech Stack:** Vue 3, Inertia 3, Tailwind 4, reka-ui, Laravel 13. Vitest comes with `vite-plus`.

**Spec:** `docs/superpowers/specs/2026-12-27-richer-interface-design.md`

## Global Constraints

- No new packages.
- Every effect takes 300 ms or less, and is off under `prefers-reduced-motion: reduce`. Spinners and skeletons repeat for as long as the wait; under reduced motion a skeleton is still and a spinner only fades.
- A wait counts as noticeable after 250 ms.
- Waiting is announced to screen readers; decoration has `aria-hidden="true"`.
- Works in light and dark, and at 390 px wide.
- Keep the wording already on each page unless a task gives new wording.
- Pages keep doing what they do: no changed props, routes or rules.
- Front-end tests: `resources/js/tests/*.test.ts`, importing from `vite-plus/test`, rendering with `renderToString` from `vue/server-renderer`. Run: `npx vp test --run`.
- After each task: `npm run types:check`, `npx vp check`, and the PHP tests named in it.

## Review Focus

1. Opening one person on the participants page is also a page visit: the list must stay, with no skeletons (Task 3).
2. Typing quickly in a search cancels earlier visits: skeletons must go once the last one finishes (Task 3).
3. The database is down: the error page must not fail while drawing itself (Task 7).
4. A record that does not exist: the page must not show Laravel's message, which names the model (Task 7).
5. A field office sees an empty list only HRD can add to: no button that leads to "No access" (Task 4).

---

### Task 1: Button that shows it is working

**Files:** Modify `resources/js/components/ui/button/Button.vue`, `ui/spinner/Spinner.vue`, `ui/skeleton/Skeleton.vue`, `.github/workflows/tests.yml`. Test `resources/js/tests/button.test.ts`.

**Interfaces:** Produces `<Button :loading="boolean">`: disables the button, sets `aria-busy="true"`, centres a `Spinner` over the label. Not for use with `as-child`.

- [ ] **Step 1: Failing tests.** Loading: output contains `disabled`, `aria-busy="true"`, `Save` and `data-slot="button-spinner"`. Not loading: none of these except `Save`. `disabled` with no `loading`: `disabled` and no spinner.
- [ ] **Step 2:** Run `npx vp test --run`. Expected: FAIL.
- [ ] **Step 3: Implement.** Keep the label in place so the width and the accessible name stay: `relative [-webkit-text-fill-color:transparent] [&>:not([data-slot=button-spinner])]:opacity-0`. Spinner: `motion-reduce:animate-pulse`. Skeleton: `motion-reduce:animate-none`.
- [ ] **Step 4:** Run again. Expected: PASS. Add a "Front-end tests" step to `tests.yml`, after "Front-end types", running `npx vp test --run`.
- [ ] **Step 5:** Commit "Let buttons show that they are working".

### Task 2: Empty state

**Files:** Create `resources/js/components/EmptyState.vue`. Test `resources/js/tests/empty-state.test.ts`.

**Interfaces:** Produces `<EmptyState title="" text?="" kind?="nothing|search|done" :icon?="LucideIcon">` with a default slot for buttons. Default kind `nothing`; default icons `Inbox`, `SearchX`, `CircleCheck`. Inside a table: `<TableEmpty :colspan="n" class="whitespace-normal">`.

- [ ] **Step 1: Failing tests.** Shows title, text and slot. No `<p>` when there is no text. `done` uses `text-ok`. The drawing has `aria-hidden="true"`.
- [ ] **Step 2:** Run; expected FAIL.
- [ ] **Step 3: Implement.** `SunRays` behind the icon at low opacity in `text-primary`; title is a `<p>` with `font-semibold`, since pages differ in heading level; text at most 46 characters wide.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit "Add one empty state for every page".

### Task 3: Skeletons while a list loads

**Files:** Create `resources/js/composables/useWaiting.ts`, `resources/js/components/ListBody.vue`. Test `resources/js/tests/waiting.test.ts`.

**Interfaces:**

- `useWaiting(): Readonly<Ref<boolean>>`: true from 250 ms after a page visit starts until none is running. Counts only visits that are GET, not `async`, not `prefetch`, have an empty `only`, and go to the path the component was opened on. Counts starts and finishes, so a cancelled visit cannot leave it on. Stops listening on unmount.
- `<ListBody :columns="number" :rows?="number">` (default 8): a `TableBody` that shows its slot, or skeleton rows while waiting, with `aria-busy` and one `sr-only` "Loading" in a `role="status"`.
- `DataPagination` needs no change: no page passes it `only`, so its visits count.

- [ ] **Step 1: Failing tests**, with `router.on` mocked and fake timers: false at 249 ms and true at 250; false after finish; start, start, finish leaves it on and a second finish turns it off; ignored for `only: ['person']`, POST, `async`, `prefetch` and another path.
- [ ] **Step 2:** Run; expected FAIL.
- [ ] **Step 3:** Implement both.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit "Show skeleton rows while a list loads".

### Task 4: Staff pages

**Files:** Modify under `resources/js/`: `components/ChooseTraining.vue`, and in `pages/`: `ActivityLog`, `Dashboard`, `Help`, `Search`, `agency-requests/Index`, `backups/Index`, `certificates/Index`, `certificates/Lists`, `choose/Training`, `collecting-officers/Index`, `collections/Index`, `documents/Index`, `documents/Show`, `email-log/Index`, `evaluations/Index`, `hrd-calendar/Index`, `mailed-receipts/Index`, `outputs/Index`, `participants/Attendance`, `participants/Index`, `participants/Manage`, `programmes/Index`, `refunds/Index`, `reports/Index`, `scanners/Index`, `speakers/Index`, `staff-passwords/Index`, `supervisory/Index`, `training-names/Index`.

- [ ] **Step 1: Empty states.** Replace each plain line with `EmptyState`. Filtered lists use `search` with a "Clear filters" button that resets that page's own filters. "Nothing is waiting" lists use `done`. Others use `nothing`, with the page's existing add button repeated only where that button is already shown to this account.
- [ ] **Step 2: Skeletons.** Use `ListBody` in tables whose filters or pages are loaded from the server: `ActivityLog`, `email-log`, `documents`, `participants/Index`, `participants/Manage`, `collections`, `programmes`. Pages that filter in the browser do not need it.
- [ ] **Step 3: Slow panels in `participants/Index`.** Replace the two "Loading" texts (restrictions, payment history) with three `Skeleton` lines, keeping `role="status"` and an `sr-only` "Loading".
- [ ] **Step 4: Check.** Run `npx vp test --run`, types, `npx vp check` and `php artisan test --compact`. Expected: only the 8 known Windows failures. In the browser, as HRD and as a field office: an empty list, a filter with no match, and Clear filters.
- [ ] **Step 5:** Commit "Give staff pages helpful empty states and skeletons".

### Task 5: Save buttons, uploads, participant and public pages

**Files:** Create `resources/js/components/UploadProgress.vue`. Modify every file from `grep -rlE ':disabled="[^"]*(processing|isLoading)' resources/js` (45 files), plus `pages/participant/{Trainings,Certificates,AgencyRequests,RegistrationConfirmed}.vue`, `pages/public/SubmitDocumentReceived.vue`, `components/public/Schedule.vue`. Test `resources/js/tests/upload-progress.test.ts`.

**Interfaces:** `<UploadProgress :progress="form.progress">`: nothing when null; otherwise a labelled `role="progressbar"` with `aria-valuenow`, and the text "Uploading, 40%". At 100 the text is "Almost done".

- [ ] **Step 1:** Failing tests for null, 40 and 100. Run; expected FAIL. Implement; expected PASS.
- [ ] **Step 2: Buttons.** Change the button that sends the form to `:loading="form.processing"`. Other reasons to be disabled stay in `:disabled`. Where one form serves several buttons, only the pressed one spins and the rest are disabled. Remove the 12 hand-placed `<Spinner>`s and label swaps such as "Uploading…". Inputs and Cancel buttons keep `:disabled`.
- [ ] **Step 3: Uploads.** Put `UploadProgress` under the file field in every form that sends a `FileDrop` file.
- [ ] **Step 4: Empty states** on the participant and public pages listed above.
- [ ] **Step 5:** Check as in Task 4, plus one upload with the browser's network slowed. Commit "Show progress on every save and upload".

### Task 6: Calm effects

**Files:** Create `resources/js/components/{CountUp,DrawnCheck}.vue`. Modify `resources/css/app.css`, `resources/js/app.ts`, the four layouts (`AppLayout`, `ParticipantLayout`, `PublicLayout`, `AuthLayout`), `pages/Dashboard.vue`, `pages/participant/{CheckIn,RegistrationConfirmed}.vue`, `components/public/{Schedule,TrainingRegister}.vue`. Test `resources/js/tests/count-up.test.ts`.

**Interfaces:** utilities `appear` (opacity only: a transform would break the fixed menu on phones) and `lift` (2 px up with a shadow, only under `@media (hover: hover)`); `<CountUp :value="number">`; `<DrawnCheck />`, decorative.

- [ ] **Step 1: Failing test.** `CountUp` rendered on the server shows the final number, formatted with commas, once in an `sr-only` element and once `aria-hidden`.
- [ ] **Step 2:** Implement `CountUp` (300 ms, `requestAnimationFrame`, straight to the final number under reduced motion) and use it for the main figures on Home. Not in tables or bars.
- [ ] **Step 3:** `DrawnCheck` replaces the check icon after checking in and after registering. `lift` goes only on cards that are links or buttons. `appear` goes on the page content in each layout, keyed by `page.component`.
- [ ] **Step 4:** Inertia progress bar: 3 px, seal blue running to flag yellow, in light and dark.
- [ ] **Step 5:** Check as in Task 4, then again with reduced motion on. Commit "Add calm effects".

### Task 7: Error pages

**Files:** Create `resources/js/pages/Error.vue`. Modify `bootstrap/app.php`, `resources/js/app.ts` (no layout for `Error`: a missing address has no session to draw one). Test `tests/Feature/ErrorPageTest.php`.

**Interfaces:** `Error.vue` takes `status: 403 | 404 | 500`. Titles: "No access", "Not found", "Something went wrong". One button: "Go to the home page" (`/`).

- [ ] **Step 1: Failing tests:** `test_a_missing_page_is_drawn_in_the_site_look` (404, component `Error`); `test_a_field_office_sees_no_access` (403); `test_a_missing_record_does_not_name_the_model` (404, does not contain `App\\Models`); `test_json_requests_still_get_json`; `test_a_failure_while_drawing_the_error_page_falls_back_to_the_plain_one` (500 with debug off and the shared props throwing); `test_maintenance_keeps_its_own_page` (503).
- [ ] **Step 2:** Run `php artisan test --compact --filter=ErrorPageTest`. Expected: FAIL.
- [ ] **Step 3: Implement** in `$exceptions->respond(...)`: only for 403, 404 and 500, only for requests that accept HTML, and for 500 only when `app.debug` is off. Build the page inside `try`; on any `Throwable` return the original response. Never pass the exception's message to the page.
- [ ] **Step 4:** Run; expected PASS. Run the full suite, split in three; expected only the 8 known failures.
- [ ] **Step 5:** Commit "Give error pages the site's look".

### Task 8: Final check

- [ ] **Step 1:** Update `help-topics.ts` only where a step names wording that changed.
- [ ] **Step 2:** Run types, `vp check`, `vp test --run`, pint, phpstan and the full PHP suite. Build with `npx vp build`.
- [ ] **Step 3:** At http://localhost:8130, in light, dark and at 390 px: Home, participants, email log, My Trainings, Certificates, Find a Training, login, a missing address.
- [ ] **Step 4:** Report. Merging and pushing wait for the user's yes.
