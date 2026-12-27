# Public Government Site Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the public pages of OTRS identify themselves as an official government service, and answer the questions people now call HRD about.

**Architecture:** Extend the shared public layout (strip, menu, footer) and the home page, and add one public Help page. Office details and outside links live in one file, so an address or link changes in one place.

**Tech Stack:** Laravel, Inertia, Vue 3, Tailwind; tests with PHPUnit and `vite-plus/test`.

**Spec:** the design the user approved in chat on 2026-12-27.

## Global Constraints

- The approved look (`2026-12-26-new-look-design.md`) stays: seal blue, yellow only for the main action, Poppins.
- Transparency Seal and Citizen's Charter link to the main CSC website. No copies here.
- No made-up details. Anything the user has not supplied is left out.
- Privacy notice and consent wording is not changed.
- Publish gate, database and packages do not change.
- WCAG 2.0 AA, in light and dark, at 360px and on a computer.
- The user's unsaved change to `resources/js/pages/participants/Index.vue` is never committed or reverted.

## Review Focus

- The device clock or time zone is wrong or abroad: the strip shows Manila time and is not announced every second (Task 1).
- The phone menu is open and the visitor follows a link: it closes, and focus is not lost (Task 1).
- Maintenance is on: Help still opens, because it holds the contact details (Task 2).
- A visitor without a login chooses "Request for my agency": they reach the login page, not an error (Task 3).
- A picture on the legacy site is missing: the text beside it still says what is offered (Task 3).

## Changed by the user while building, 2026-12-27

These win over the tasks below.

- Work on `main`, with one commit, instead of a branch.
- No links to "Verify a document" on the public site: it is for internal use. The QR codes on printed documents and certificates still open their page.
- No "I want to" shortcuts.
- The training schedule is a calendar of dates beside the list (`ScheduleCalendar.vue`, `lib/schedule.ts`), not a row of months.

---

### Task 1: Government strip, phone menu and footer

**Files:**

- Create: `resources/js/lib/office.ts`, `resources/js/components/public/GovernmentStrip.vue`, `resources/js/tests/government-strip.test.ts`
- Modify: `resources/js/layouts/PublicLayout.vue`

**Interfaces:**

- Produces: `OFFICE: { name, email, phone, phoneHref }`, `GOVERNMENT_LINKS: { label, href }[]`, `manilaTime(now: Date): string`, all from `@/lib/office`.

Values:

| Item              | Value                                                                                                  |
| ----------------- | ------------------------------------------------------------------------------------------------------ |
| Email             | `roncr.hrd@csc.gov.ph` (from the maintenance page)                                                     |
| Phone             | `(02) 8781-1156`, `tel:+63287811156` (same)                                                            |
| Transparency Seal | `https://web.csc.gov.ph/iTransparency/transparency.php`                                                |
| Citizen's Charter | `https://csc.gov.ph/phocadownload/userupload/paio/citizens_charter/2023/CSC_CC_5th%20Edition_2023.pdf` |
| CSC website       | `https://www.csc.gov.ph/`                                                                              |

- [ ] **Step 1: Write the failing test.** `manilaTime(new Date('2026-12-26T16:30:00Z'))` contains `December 27, 2026` and `12:30`. The rendered strip contains `Republic of the Philippines` and `Philippine Standard Time`, and no `aria-live`.
- [ ] **Step 2:** Run `npx vp test --run`. Expected: FAIL.
- [ ] **Step 3:** Build `office.ts` and the strip. Use `Intl` with `timeZone: 'Asia/Manila'`; update once a minute, and clear the timer on unmount. The time comes from the visitor's device: mark it `shortcut: device clock, use the server or PAGASA time if the office needs it exact`.
- [ ] **Step 4:** Layout. Put the strip above the logo and move the page tops down by its height. Menu: Trainings, Verify a document, Help, login. Below `md`, show a labelled menu button that opens the existing `Sheet`, closing on every Inertia navigation.
- [ ] **Step 5:** Footer in four groups: Contact, Services, Policies (the existing privacy notice), Government (`GOVERNMENT_LINKS`). Keep Facebook, Staff login, copyright and the visitor counter.
- [ ] **Step 6:** Run `npx vp test --run`, `npm run types:check` and `npx vp check`. Expected: PASS. Commit.

The Help link needs Task 2's route, so add it there.

### Task 2: Public Help page

**Files:**

- Create: `resources/js/pages/public/Help.vue`, `resources/js/lib/public-help.ts`
- Modify: `routes/web.php`, `resources/js/layouts/PublicLayout.vue`, `tests/Feature/PublicSiteTest.php`, `tests/Feature/MaintenanceModeTest.php`

**Interfaces:**

- Consumes: `OFFICE`, `GOVERNMENT_LINKS`.
- Produces: `GET /help-and-contact`, named `public.help`. `/help` is already the staff guide. `PUBLIC_QUESTIONS: { question, answer }[]`.

- [ ] **Step 1: Write the failing tests.** `/help-and-contact` returns 200 with component `public/Help` for a visitor; it also returns 200 while maintenance is on.
- [ ] **Step 2:** Run `php vendor/bin/phpunit --filter "PublicSiteTest|MaintenanceModeTest"`. Expected: the new tests FAIL.
- [ ] **Step 3:** Add the route beside `verify`, outside the `maintenance` group.
- [ ] **Step 4:** Build the page with four headed sections, nothing folded away:
    - **Questions:** Do I need an account? I registered before, do I need a new one? When is my slot confirmed? How do I join an online training? How is my attendance recorded? How do I withdraw or ask for a refund? Where is my certificate? How do I check that a certificate is genuine? Check each answer against the page it describes before writing it.
    - **Contact:** email and phone from `OFFICE`.
    - **Accessibility:** what works (keyboard, skip link, text size, reduced motion, dark mode) and the email address for reporting a problem. Do not claim conformance.
    - **Site map:** every public page, by its generated route.
- [ ] **Step 5:** Add Help to the menu and footer. Run the tests from Step 2, then types and `npx vp check`. Expected: PASS. Commit.

### Task 3: Home page

**Files:**

- Modify: `resources/js/pages/public/Landing.vue`, `tests/Feature/AgencyRequestTest.php`

- [ ] **Step 1:** Add a test that a visitor without a login who opens `my-trainings.agency-requests.index` is taken to the participant login, unless one exists. Run it. If it fails, stop and report: that is a separate fault.
- [ ] **Step 2:** Add "I want to" between the top and the schedule, five links: Register for a training (the schedule), Upload my payment, Get my certificate, Verify a document, Request a training for my agency.
- [ ] **Step 3:** Attend step reads: "Face to face: show your QR code at the venue. Online: scan the code shown in the session and check in."
- [ ] **Step 4:** Put the six request steps and the package rates in the page as text, with the pictures kept. **Blocked until the user sends the two pictures:** they are not on this computer. Until then, add a short text saying what each picture covers, and HRD's email for a readable copy.
- [ ] **Step 5:** Run types, `npx vp check`, `npx vp test --run` and `php vendor/bin/phpunit --filter "PublicSiteTest|AgencyRequestTest"`. Expected: PASS. Commit.

### Task 4: Accessibility and final check

- [ ] **Step 1:** In the browser, check Home, Trainings, Help, Verify, Register and Participant login at 360px and 1440px, light and dark: keyboard only, visible focus, heading order, contrast, 200% zoom, no sideways scrolling, and menu open and close.
- [ ] **Step 2:** Fix what fails in the public pages. Report anything outside them. The tutorial video needs captions, which HRD must supply.
- [ ] **Step 3:** Run the full PHP suite, `npx vp test --run`, types and `npx vp build`. Expected: only the 8 Windows failures already known.
- [ ] **Step 4:** Commit. Merging and going live each need a separate yes.

## Waiting for the user

Office address; official Republic and Transparency seal files (plain links until then); 2027 training calendar link; corrected privacy text; the two guideline pictures; video captions.

## Left out

- GOV.PH and directory link: on 2026-12-27 `www.gov.ph` showed only "Opening soon".
- Freedom of Information link: none was found on the CSC home page.
