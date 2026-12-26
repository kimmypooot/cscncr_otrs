# Certificates Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** HRD can issue five certificate formats, to paid participants or a pasted list, and download, email or regenerate many at once.

**Architecture:** A new `issued_certificates` table holds everything printed on a certificate. `CertificatePdf` (FPDF) draws from that row alone, `CertificateService` holds the rules, and controllers stay thin. The existing `/verify/{token}` route also answers for certificates.

**Tech Stack:** Laravel 13, Inertia 3, Vue 3, shadcn-vue, FPDF 1.86 and phpqrcode (both vendored), PHPUnit 12. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-26-certificates-design.md`

## Global Constraints

- PHP 8.4 with **no GD and no Imagick**. Never call `image*()` functions. `getimagesize()` is allowed: it is not part of GD.
- No queue and no scheduler: everything runs inside the request.
- No existing table is altered, and no foreign keys point at legacy tables.
- **The GitHub repo is public.** Never commit the certificate artwork, any signature, Calibri, Mirante, or a sample carrying the real artwork or signature.
- Only HRD issues, regenerates, emails, uses pasted lists and edits the signatory. Field offices view and download for their own participants.
- Completed is required for every format. Paid is required for every format except Appearance, unless `Training::feeLabel() === 'Free'`. A promissory note is not Paid.
- The e-signature prints on Online trainings only.
- Limits: 500 per "issue to everyone" click, 200 names per list, 200 per ZIP or regenerate, 50 per email.
- Number: `CSCNCR-<training year>-<5 digits>`. Token: 64 lowercase hex characters.
- Follow `docs/PORTING_BRIEF.md`: shadcn components, Wayfinder routes, audit every action, never touch the live database.
- Office name as printed: `Civil Service Commission National Capital Region`.

## Review Focus

1. **A pasted name with a character the PDF font cannot print** (e.g. `Ş`): refuse and name the line, never print `?`. Task 7.
2. **Issue clicked twice, or two HRD users at once**: one certificate and one number. Task 4.
3. **A participant with no training dates**: still gets a certificate, numbered by the issue year. Task 4.
4. **A signature PNG that FPDF cannot read** (interlaced or 16-bit): refused at upload, not when issuing. Task 2.
5. **A participant moved to another office or deleted after issue**: the certificate still verifies, the current office can open it, and if deleted only HRD can. Task 5.

## Files

| File                                                                                    | Purpose                                           |
| --------------------------------------------------------------------------------------- | ------------------------------------------------- |
| `app/Enums/CertificateType.php`                                                         | The five formats and their rules                  |
| `app/Models/IssuedCertificate.php`, `CertificateBatch.php`                              | New tables                                        |
| `app/Support/CertificateSignatory.php`                                                  | Reads and saves the signatory                     |
| `app/Support/CertificatePdf.php`                                                        | Rewritten: draws the five formats                 |
| `app/Services/CertificateService.php`                                                   | Issue, regenerate, email, ZIP                     |
| `app/Http/Controllers/CertificateController.php`                                        | Training page, download, batch actions            |
| `app/Http/Controllers/CertificateListController.php`                                    | Pasted lists                                      |
| `app/Http/Controllers/CertificateSignatoryController.php`                               | Signatory page                                    |
| `app/Mail/CertificateIssued.php`, `resources/views/mail/certificate-issued.blade.php`   | Email with the PDF                                |
| `resources/js/pages/certificates/{Index,Lists,Signatory}.vue`, `verify/Certificate.vue` | Screens                                           |
| `resources/fonts/fpdf/`                                                                 | Converted Carlito and Roboto, with their licences |

---

### Task 1: Setup, formats and tables

**Files:** Create `app/Enums/CertificateType.php`, the two models, `database/migrations/2026_12_26_000001_create_certificate_tables.php`, `tests/Feature/CertificateTypeTest.php`. Modify `config/otrs.php`, `.env.example`.

**Interfaces, produces:**

- `enum CertificateType: string` with `Completion='completion'`, `Certification='certification'`, `Appearance='appearance'`, `Merged='merged'`, `MergedCertification='merged_certification'`; methods `label(): string`, `provesCompletion(): bool`, `sheets(): array`, `allowedFor(string $mode): bool`
- `IssuedCertificate` columns: `id, type, participant_id?, certificate_batch_id?, recipient_name, recipient_position?, recipient_agency?, number? unique, token unique(64), training_name, date_text, starts_on?, ends_on?, mode, venue, hours?, hour_type?, file_path?, issued_by, issued_at, regenerated_at?, emailed_at?`, timestamps, unique `(participant_id, type)`; methods `participant()`, `batch()`, `verifyUrl(): string`
- `CertificateBatch` columns: `id, type, training_name, starts_on, ends_on, mode, venue, hours?, hour_type?, issued_by`, timestamps
- Config `otrs.certificates`: `number_prefix` (`CSCNCR`), `office_name`, `office_address` (env `CERTIFICATE_OFFICE_ADDRESS`), `background` (env `CERTIFICATE_BACKGROUND`, an absolute path outside the repo)

- [ ] **Step 1:** Create branch `certificates`. Run `composer install` and `npm ci`, and copy `.env.example` to `.env` with `DB_CONNECTION=sqlite`, never the live database.
- [ ] **Step 2:** Copy `C:/xampp/php/php.ini` to the scratchpad and comment out `extension=gd` there. Run every test below as `php -c <that file> vendor/bin/phpunit`, to match the live server. Do not edit XAMPP's own file.
- [ ] **Step 3:** Run the whole suite and record the result as the baseline. Report any failure that was there before the work began.
- [ ] **Step 4: Failing tests**

```php
public function test_only_an_appearance_does_not_prove_completion(): void
{
    $not = array_filter(CertificateType::cases(), fn ($t) => ! $t->provesCompletion());
    $this->assertSame([CertificateType::Appearance], array_values($not));
}

public function test_combined_sheets_are_for_face_to_face_only(): void
{
    foreach (['Online', 'Hybrid'] as $mode) {
        $this->assertFalse(CertificateType::Merged->allowedFor($mode));
        $this->assertFalse(CertificateType::MergedCertification->allowedFor($mode));
        $this->assertTrue(CertificateType::Completion->allowedFor($mode));
    }
    $this->assertTrue(CertificateType::Merged->allowedFor('Face to Face'));
}

public function test_a_participant_has_one_certificate_per_format(): void
// Insert two rows with the same participant_id and type: expect UniqueConstraintViolationException.
```

- [ ] **Step 5:** Run them: they fail because the class is missing. Implement, then run again: PASS. `verifyUrl()` builds the address as `DocumentService::verifyUrl()` does.
- [ ] **Step 6:** Commit "Add certificate formats and tables".

### Task 2: Signatory

**Files:** Create `CertificateSignatory`, `CertificateSignatoryController`, `certificates/Signatory.vue`, `tests/Feature/CertificateSignatoryTest.php`. Modify `routes/certificates.php`, `AppSidebar.vue` (Manage group, HRD only, "Certificate Signatory").

**Interfaces, produces:**

- `CertificateSignatory::current(): array{name:?string,title:?string,signature:?string}`, where `signature` is a resolved absolute path
- `CertificateSignatory::save(string $name, string $title, ?UploadedFile $signature, StaffUser $actor): void`
- Routes behind `auth` and `hrd`: `GET/POST certificate-signatory` (`certificate-signatory.edit`, `.update`) and `GET certificate-signatory/image` (`.image`, `Cache-Control: private, no-store`)

Rows go in `system_settings` under `certificate_signatory_name`, `_title` and `_signature`, using the same upsert as `MaintenanceMode::save()`. Values are stored raw, not HTML-encoded. The PNG goes to `certificates/signatures/<random>.png` through `SecureStorage`; the previous file is kept.

- [ ] **Step 1: Failing tests:** `test_hrd_saves_the_signatory` (values read back, file inside the secure root, audit action `CERTIFICATE_SIGNATORY_CHANGED`); `test_a_field_office_cannot_see_or_change_it` (403 on all three routes); `test_saving_without_a_new_image_keeps_the_old_one`; `test_a_png_fpdf_cannot_read_is_refused` (interlaced PNG and 16-bit PNG each give an error on `signature`, and nothing is saved). Extend `rgbaPngBytes()` from `CertificateTest` to set bit depth and interlace.
- [ ] **Step 2:** Run: FAIL. Implement. Validate with `mimes:png|max:1024`, then place the image on a throwaway `\FPDF` page and turn its exception into: `This PNG cannot be printed. Save it again as a normal 8-bit PNG without interlacing.`
- [ ] **Step 3:** Run: PASS. Commit "Let HRD set the certificate signatory".

### Task 3: Drawing the five formats

**Files:** Rewrite `app/Support/CertificatePdf.php`. Create `resources/fonts/fpdf/*`, `tests/Unit/CertificatePdfTest.php`. Modify `third_party/NOTICE.md`, `QrCodeService.php`. Remove the old wording test and the `addCertificate()` calls from `CertificateTest.php`.

**Interfaces:**

- Consumes: `IssuedCertificate`, `CertificateSignatory::current()`
- Produces: `CertificatePdf::render(IssuedCertificate $c, array $signatory, bool $compress = true): string` (PDF bytes); `CertificatePdf::canPrint(string $text): bool`; `QrCodeService::matrix(string $url): array` (level H, no logo)

Fonts: convert Carlito Regular and Bold and Roboto Regular and Bold, all under the SIL Open Font License, with FPDF 1.86's own `makefont` (`cp1252`, embedded, subset). Commit the `.php` and `.z` output and the licence texts. Load with `AddFont($family, $style, $file, $dir)`.

Layout. Positions are the top of each line in px on a 794 x 1123 sheet (mm = px x 25.4 / 96). They are starting values; correct them by eye in Step 4. The background covers the sheet.

| Completion                                                            | top                                 | font                                        |
| --------------------------------------------------------------------- | ----------------------------------- | ------------------------------------------- |
| `This`                                                                | 223                                 | Carlito 19px                                |
| `CERTIFICATE OF COMPLETION`                                           | 257                                 | Roboto Bold 32px, `#ec1c2d`                 |
| `is given to`                                                         | 310                                 | Carlito 19px                                |
| Name, uppercase, in a 643px box                                       | 355                                 | Carlito Bold 35px, shrinks to 24, `#2a338f` |
| Rule, x 189 to 605                                                    | 408                                 | 1px `#2a338f`                               |
| `for having successfully completed the`                               | 416                                 | Carlito 19px                                |
| Training title, in a 780px box, wraps                                 | 442                                 | Carlito Bold 32px, shrinks to 27, `#2a338f` |
| `(Credit of Twenty-four [24] Technical Training Hours)`               | 490                                 | Carlito 19px                                |
| Online: `conducted online by the` / office name + ` on` / dates + `.` | 524, 550, 577                       | Carlito 19px                                |
| Otherwise: `held on <dates> at the` / `<venue>.`                      | 524, 554                            | Carlito 19px                                |
| `Given this 4th day of March 2026.`                                   | 622 online, 599 otherwise           | Carlito 19px                                |
| Signature name, then title 34px below                                 | given + 110, kept within 762 to 858 | Carlito Bold 19px, Carlito 17px             |

Each extra title line moves everything below it down by one line height. The e-signature fits a 204 x 80px box, centred just above the name.

| Letter formats | Certification                                            | Appearance                                               |
| -------------- | -------------------------------------------------------- | -------------------------------------------------------- |
| Title          | `Certification`, top 265, Roboto Bold 35px               | `Certificate of Appearance`, top 257, 37px               |
| Body box       | top 363, left 106, width 582, Roboto 13pt, shrinks to 11 | top 360, left 98, width 597, Carlito 15pt, shrinks to 13 |

- **Certification body:** `This is to certify that **<NAME>**, <position> of the <agency>, attended the **<training>** <held> on <dates> with <hours in words> (<hours>) <level> Training Hours.` / `Issued this <nth> day of <Month Year> for whatever purpose it may serve.` Leave out position or agency when blank.
- **Appearance body:** `This is to certify that **<NAME>** attended the **<training>** on <dates>, <held>.` / `This further certifies that this Certificate of Appearance shall not substitute for the Certificate of Training which shall only be issued upon full payment of the registration fee and completion of the required training hours.` / `Issued this <nth> day of <Month Year> at the <place> for whatever purpose it may serve.`
- **`<held>`:** Online `held online via <venue>`; Hybrid `held via a hybrid (in-person and online) setup`; Face to Face `held at the <venue>`.
- **`<place>`:** office name and address for Online, otherwise the venue.
- The "given" and "issued" date is the training's last day, or the issue date when there are no dates.
- QR code bottom left, with `Cert No: <number>` under it, on formats that prove completion. Combined formats are A4 landscape: two sheets scaled to 0.7065, the right one starting at x 562px, with the QR code on the left sheet only.
- Bold runs inside justified text: split into words that keep their style, fill each line greedily using `GetStringWidth()`, and spread the spare width between words on every line except the last of a paragraph.

- [ ] **Step 1: Failing tests** (uncompressed output; assert on text): each format renders as `%PDF` with GD absent; Completion contains the office name and number; Appearance contains neither `Cert No` nor QR squares; the signature image appears for Online and not for Face to Face or Hybrid; Merged is one landscape page; `PEÑA` prints; a 120-character title and a 60-character name stay inside their boxes (assert with `GetStringWidth`); `canPrint('PEÑA')` is true and `canPrint('Ş')` is false.
- [ ] **Step 2:** Run: FAIL. Implement. Run: PASS.
- [ ] **Step 3:** Confirm that issuing 200 certificates in one test finishes and record how long it takes. If it is near 60 seconds, report it before going on.
- [ ] **Step 4:** Write one sample of each format to the scratchpad, with placeholder artwork and signatory. Open each, compare it with the table, adjust positions, and scan every QR code with a phone.
- [ ] **Step 5:** Commit "Draw the five certificate formats".

### Task 4: Issuing rules

**Files:** Modify `CertificateService.php`, `tests/Feature/CertificateTest.php`.

**Interfaces, produces:**

- `issueFor(Participant $p, CertificateType $type, string $venue, ?int $hours, ?string $hourType, StaffUser $actor): IssuedCertificate`
- `issueForTraining(Training $t, CertificateType $type, string $venue, ?int $hours, ?string $hourType, StaffUser $actor): array{issued:int,skipped:int,held:int,remaining:int}`
- `heldForPayment(Participant $p, ?Training $t, CertificateType $type): bool`
- `write(IssuedCertificate $c): void` draws and stores the file; `regenerate(IssuedCertificate $c, StaffUser $actor): void`
- `notReady(string $mode): ?string`, the reason nothing can be issued yet

Rules, in order: HRD only (403); `notReady()`; Completed; mode comes from `ParticipantService::trainingOf()`, and if that is null, refuse with `This participant's training could not be matched. Check their training dates.`; format allowed for the mode; not held. Hours and level are required except for Appearance.

`notReady()` checks the artwork file, office address and signatory name, plus the signature for Online.

Numbering, the insert, drawing and saving `file_path` happen in one transaction inside `Cache::lock('certificate-numbers', 300)->block(30, ...)`. An existing row for the same participant and format is returned unchanged. The next number is the highest for that year plus one. The file is `admin/hrd/certificates/issued/<id>.pdf`, written to a temporary name and then renamed. For formats that prove completion, also set `participants.cert_file`.

"Issue to everyone without one" skips people who hold that format. For Completion it also skips people with a `cert_file` and **no** `issued_certificates` row, which is what "earlier format" means. Do not test `cert_file` alone, because a Certification fills it too.

- [ ] **Step 1: Failing tests**
    - `test_a_field_office_cannot_issue` (403; replaces the tests that let it)
    - `test_unpaid_participants_are_held`: Pending and Promissory Note are refused for the four proving formats, and Appearance is issued
    - `test_a_free_training_is_not_held` (fee `''`, `'0'`)
    - `test_issuing_twice_returns_the_same_certificate` (one row, one number)
    - `test_numbers_run_in_order_per_training_year` (`CSCNCR-2026-00001`, `-00002`, then `CSCNCR-2027-00001`)
    - `test_no_training_dates_still_issues`
    - `test_online_without_a_signature_issues_nothing` (no row, no file), and the same for missing artwork
    - `test_an_earlier_certificate_file_is_unchanged` (same hash after issuing Completion)
    - `test_someone_with_only_a_certification_still_gets_a_completion_in_bulk`
    - `test_a_failed_drawing_leaves_no_row_or_number`
    - `test_regenerating_keeps_number_and_token_and_uses_the_corrected_name`
- [ ] **Step 2:** Run: FAIL. Implement. Audit `CERTIFICATE_GENERATED`, `CERTIFICATES_ISSUED` and `CERTIFICATE_REGENERATED`. Run the whole file: PASS.
- [ ] **Step 3:** Commit "Issue the five formats, held until paid".

### Task 5: The training's Certificates page

**Files:** Modify `CertificateController.php`, `IssueCertificateRequest.php`, `routes/certificates.php`, `certificates/Index.vue`, `CertificateTest.php`.

**Interfaces, produces:**

- `certificates.generate` and `certificates.store` move behind `hrd` and accept `type, venue, hours, hour_type`
- New `GET certificates/{certificate}/file` (`certificates.file`): HRD opens any; a field office only through `assertCanManage()` on the live participant; no participant means HRD only
- `certificates.download` stays for earlier-format files
- Row props: `id, name, office, officeLabel, payment, held, earlier, certificates: [{id, label, number}]`; page props add `types, venue, canIssue, notReady`

- [ ] **Step 1: Failing tests:** field office gets 403 on `generate` and `store`; it opens its own participant's file but not another office's; after a transfer the new office can open it and the old one cannot; after the participant is deleted HRD can open it and a field office gets 403; the list sends no email address, token or file path.
- [ ] **Step 2:** Implement to match the spec's sketch. Hide issuing controls when `canIssue` is false. Show `notReady` as an alert and disable issuing. Show "Held until paid" in place of the Issue button.
- [ ] **Step 3:** Run the tests and `npm run types:check`: PASS. Commit "Certificates page with formats and payment hold".

### Task 6: Several at once

**Files:** Create `CertificateIssued.php` and its view. Modify the service, controller, routes, `Index.vue`, `CertificateTest.php`.

**Interfaces, produces:**

- `zip(Collection $certificates): string` (temporary file path); `email(Collection $certificates, StaffUser $actor): array{sent:int,failed:list<string>}`
- `POST certificates/zip` (`auth`), `POST certificates/email` and `POST certificates/regenerate` (`hrd`), each taking `ids[]`

- [ ] **Step 1: Failing tests:** the ZIP holds exactly the chosen files, with two people of the same name kept apart by number or id; a field office's ZIP containing one foreign id gives 403 and no file; email attaches the PDF, sets `emailed_at` and stops after three failures in a row; a field office gets 403 on email and regenerate; 201 ids for ZIP and 51 for email are refused; every action is audited.
- [ ] **Step 2:** Implement with `ZipArchive` and `deleteFileAfterSend()`. Copy the sending loop's shape from `ParticipantNoticeService`. The ticked box is a certificate, so someone with two formats has two boxes.
- [ ] **Step 3:** Run: PASS. Commit "Download, email and regenerate several certificates".

### Task 7: Pasted lists

**Files:** Create `CertificateListController.php`, `certificates/Lists.vue`, `tests/Feature/CertificateListTest.php`. Modify the service, routes, `AppSidebar.vue` ("Certificates from a List", HRD only).

**Interfaces, produces:** `issueList(array $details, array $people, StaffUser $actor): CertificateBatch`; `GET/POST certificate-lists` (`certificate-lists.index`, `.store`) and `GET certificate-lists/{batch}` (`.show`), all behind `hrd`.

- [ ] **Step 1: Failing tests:** tabs and `|` both split name, position and agency; blank lines are ignored; 201 names are refused; a line with no name, or with `Ş`, is refused with its line number and nothing is issued; one failure in the list leaves no rows; Appearance rows have no number; a field office gets 403 everywhere; emailing a list certificate is refused with `Certificates issued from a list have no email address.`
- [ ] **Step 2:** Implement in one transaction under the Task 4 lock, with `set_time_limit(300)`. The payment hold does not apply, because there is no OTRS payment record; say so on the page. List earlier batches with who issued them, and reuse the Task 6 actions on a batch.
- [ ] **Step 3:** Run: PASS. Commit "Issue certificates to a pasted list".

### Task 8: Public check

**Files:** Create `verify/Certificate.vue`, `tests/Feature/CertificateVerificationTest.php`. Modify `VerificationController.php`, `verify/Landing.vue`.

- [ ] **Step 1: Failing tests:** a certificate token shows exactly `name, type, number, training, dates, issued_on`; an Appearance token gives 404; an unknown token gives 404 and is still logged as `VERIFY_NOT_FOUND`; a draft document still gives 404; a participant's later deletion changes nothing. `DocumentVerificationTest` must pass unmodified.
- [ ] **Step 2:** Implement: document first, then certificate. Only when both miss does the existing not-found path run. Mention certificates on the Landing page.
- [ ] **Step 3:** Run both files: PASS. Commit "Verify certificates by QR code".

### Task 9: Participant's Certificates page

**Files:** Modify `MyTrainingsController.php`, `participant/Certificates.vue`, `resources/js/types/participant.ts`; extend the existing test for that page, or create `ParticipantCertificateTest.php`.

**Interfaces, produces:** `GET my-trainings/certificates/{certificate}` (`my-trainings.certificate`); each registration gains `certificates: [{id, label, number}]`. The existing `file` action stays for earlier-format files.

- [ ] **Step 1: Failing tests:** the participant sees all their formats and opens each; another email address gets 404; signed out is redirected; responses are `private, no-store`.
- [ ] **Step 2:** Implement. The route must not collide with `my-trainings.section`. Run: PASS. Commit "Show participants all their certificates".

### Task 10: Final checks

- [ ] **Step 1:** Update the README: new tables, HRD-only issuing, the payment hold, the two environment keys, and that artwork stays out of the repo.
- [ ] **Step 2:** Run at the same time: the full PHPUnit suite, `vendor/bin/phpstan analyse`, `composer lint:check`, `npm run check` with `npm run types:check`, and `npm run build`. Compare with the Task 1 baseline.
- [ ] **Step 3:** In a browser on the SQLite database: issue each format, hold an unpaid participant, issue a list, ZIP, email to the log mailer, scan a QR code, and sign in as a field office and as a participant.
- [ ] **Step 4:** Run `git diff main --stat` and confirm no artwork, signature or restricted font is included.
- [ ] **Step 5:** Hand over the sample PDFs for NCR's approval. **Do not push, merge, or run the migration on the live database** without a separate go-ahead for each.
