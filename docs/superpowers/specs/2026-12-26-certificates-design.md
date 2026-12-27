# Certificates: design

Date: 2026-12-26. Status: **decisions answered 2026-12-26; build plan written, waiting for review.** Nothing is built.

Step 1 of bringing the csc-tims work into OTRS without IMIS. The new look and the
small fixes (duplicate notice, drag-and-drop, training order) are later steps.

## Why

OTRS issues one plain certificate layout, only to registered participants, one
file at a time. csc-tims issues five formats, also to a list of names, and
handles many certificates at once. NCR staff should be able to do the same.

## Decisions

Answered on 2026-12-26:

1. **Only HRD issues certificates**, in every format, because the Regional Director
   signs them. Only HRD regenerates and emails them too. Field offices can view and
   download those of their own participants. This removes their current ability to
   issue.
2. **The Regional Director is the only signatory**, on all five formats.
   _Changed by NCR on 2026-12-27:_ the Regional Director signs the Completion; the
   Chief Human Resource Specialist signs the Certification and the Appearance. A
   combined format has the signatory of each half.
3. **Certificates are held until the participant is marked Paid.** A promissory note
   does not count. The Certificate of Appearance is not held, because it only says
   they attended. _My call:_ a training with no fee has nothing to hold for.

Still needed from NCR before any real certificate is issued: the background artwork,
approval of the wording, the office address, and the Regional Director's name and
title as printed. HRD uploads the signature in OTRS. Until the artwork, address and
name are set, OTRS refuses to issue.

## What staff will see

### Issuing to participants (the existing Certificates page of a training)

```
Certificates: <training>                             March 2-4, 2026
Format [Certificate of Completion v]  Hours [24]  Level [Technical v]
Venue or platform [Zoom____________]       [Issue to everyone without one]

3 selected   [Download ZIP] [Email] [Regenerate]
[x] Name               Office  Payment  Certificates
[x] DELA CRUZ, JUAN    MNL     Paid     Completion CSCNCR-2026-00012
[x] SANTOS, MARIA      QC      Paid     Earlier format
[ ] REYES, PEDRO       QC      Paid     Not issued              [Issue]
[ ] CRUZ, ANA          QC      Pending  Held until paid
```

Field offices see this list for their own participants, with Download ZIP only.

| Format                                          | Number and QR code             | Held until paid | Training mode |
| ----------------------------------------------- | ------------------------------ | --------------- | ------------- |
| Certificate of Completion                       | Yes                            | Yes             | Any           |
| Certification                                   | Yes                            | Yes             | Any           |
| Certificate of Appearance                       | No                             | No              | Any           |
| Completion + Appearance, one landscape sheet    | Yes, on the Completion half    | Yes             | Face to Face  |
| Certification + Appearance, one landscape sheet | Yes, on the Certification half | Yes             | Face to Face  |

- Only participants marked Completed are listed or accepted, as today.
- One certificate per participant per format. Issuing again changes nothing;
  Regenerate is the way to correct one.
- "Issue to everyone without one" works on the chosen format, up to 500 a click,
  and says how many remain, as today.
- For Completion, someone who already holds an earlier-format certificate counts
  as having one.
- The venue starts as the training's Location and can be corrected before issuing.

The repo notes that 89 of 90 trainings were Online when it was written, so the
two combined sheets will rarely be available.

### Issuing to a pasted list (new page, HRD only)

HRD enters the training name, dates, mode, venue, hours, level and format, then
pastes up to 200 lines of name, position and agency, separated by tabs or `|`.

OTRS dropped the old upload of names for a reason:
nobody checked them. So these certificates are marked "Issued from a list", kept
on their own page with who issued them, and logged. They have no OTRS account or
email address, so they can be downloaded and regenerated but not emailed.

### Working on several at once

Tick certificates, then:

- **Download ZIP**, up to 200. Field offices can do this for their own participants.
- **Email**, up to 50 at a time because OTRS sends while the page waits: sends each participant their PDF, for a first sending or a re-send.
  It stops after three failures in a row and lists who was not reached, as the
  existing participant emails do. Issuing does not send email by itself.
- **Regenerate**, up to 200: redraws from the current record. The number and QR code stay
  the same, so printed copies still verify.

Regenerating asks for the same things as issuing: still completed, still paid,
training still matched. For a pasted list, HRD can also correct the names, and
the training, dates and mode for everyone on it at once.

Every action re-checks each record. Another office's certificate is refused even
if its id is posted by hand.

### Signatory (new page, HRD only)

HRD saves the Regional Director's name, title and PNG signature.

- The e-signature prints on Online trainings only. Face to Face and Hybrid
  certificates leave space for signing by hand, as in csc-tims.
- If the signature has not been uploaded, Online certificates are not issued and
  the message says why.
- The image is stored outside the web root and shown only to HRD.
- Changing it affects later certificates and regenerated ones, not issued files.

### Checking a certificate (public)

The QR code opens the verify address that documents already use. The page shows
the holder's name, format, number, training, dates and the day it was
recorded in OTRS, which can be later than the date printed. It shows no
email, office or payment details. An Appearance has no QR code and no page.

### Participants

Their Certificates page lists every certificate issued to them, including ones
in the earlier format.

## Approaches

1. **Extend the PDF library OTRS already has, FPDF (chosen).** It needs no image
   tools on the server, measures text itself and reads PNG and JPEG directly. The
   cost is redrawing the five layouts in FPDF code, because the csc-tims
   templates cannot be reused.
2. **Copy the csc-tims code (dompdf templates).** The closest copy, but its text
   measuring calls PHP's GD, which the OTRS server lacks, and it adds two
   libraries. Rejected because it would work here and fail on the live server.
3. **Keep the plain layout and change only its wording.** The smallest change,
   but it gives up the artwork, signatures and QR code. Rejected because it does
   not deliver what was asked for.

## How it is built

**Drawing.** Extend `CertificatePdf` with the background, fonts, five layouts,
signature and QR code. The QR code is drawn as filled squares from the encoder in
`QrCodeService`, so it needs no image. FPDF does not justify text that mixes bold
and regular words, which the two letter formats need, so that is a small new
routine. Fonts are converted once on a developer machine and committed. _My call:_
use Carlito, a free font with the same letter widths as Calibri, and Roboto. The
Mirante font csc-tims uses for names is left out until its licence is confirmed.

**Public repo.** The GitHub repository is public, so the artwork and signature are
stored on the server outside the web root and never committed. A blank certificate
anyone can download would make forging one easy.

**New tables.** One Laravel migration that only creates tables. No column of an
existing table changes, and there are no foreign keys to the old site's tables.

- `issued_certificates`: format, participant id or batch id, name, position and
  agency as printed, number (unique), verification token, training name, dates,
  mode, venue, hours, level, file path, who issued it, and when it was issued,
  regenerated and emailed. Unique on participant and format.
- `certificate_batches`: one row per pasted list.

The signatory's details go in rows of the existing `system_settings` table, as the
maintenance switch does.

The printed details are kept on the certificate itself, so it still verifies if
the participant is later moved or deleted.

**Existing certificates.** Their files are never overwritten or deleted. New
files get new names. `participants.cert_file` is still written, pointing to the
newest certificate that proves completion, because older code reads it.
Regenerating an earlier-format certificate issues a new numbered Completion.

**Numbers.** `CSCNCR-2026-00001`, counted per training year and handed out under
a lock so two people issuing together cannot get the same one. _My call:_ the
prefix, which keeps NCR numbers distinct from Region VIII's.

**Verification.** Certificate tokens have the same shape as document tokens and
use the same `/verify/{token}` route: documents are looked up first, then
certificates. The old site needs no new forwarding rule, and the existing limit
on attempts still applies.

**Rules and logging.** They stay in `CertificateService`, which checks every
record through `ParticipantService::assertCanManage()`. Issue, regenerate, email,
ZIP download and signature changes are all written to the audit log.

## Tests

- Each format renders with GD and Imagick absent, with long names, long titles,
  `ñ`, and one-day and multi-day dates.
- A field office is refused on every issuing, email, regenerate, list and signatory
  route, and on viewing or downloading another office's certificates.
- Nobody who is not Completed can be issued any format, and nobody who has not paid
  can be issued one that proves completion, unless the training is free.
- Numbers are unique, and regenerating keeps the number and token.
- An Online certificate with no signature uploaded issues nothing.
- The verify page shows only the allowed fields, and document checks still work.
- Earlier-format files are unchanged on disk after issuing and regenerating.
- A sample of each format is printed, checked by eye and its QR code scanned.

## Going live

1. Build and test on a separate branch and a test database.
2. HRD approves printed samples with NCR's artwork, wording and signatory.
3. Back up the live database, review the migration's output with `--pretend`,
   and run it only on an explicit go-ahead.
4. HRD uploads the signature, issues one certificate and scans it.

If something goes wrong, the previous code can be restored: the new tables do not
affect the old site, and the earlier certificate files are still in place.

## Left out

- Anything from IMIS.
- Revoking a certificate. csc-tims has it. Without it, a certificate issued by
  mistake can be corrected but not cancelled.
- Issuing by itself after a training ends, and holding a certificate for an
  evaluation. OTRS has no scheduled jobs and no evaluations.
- A searchable register of every certificate across trainings.

## Not verified yet

- The live server's PHP tools, taken from this repo's notes, not checked directly.
- That the live server has PHP's ZIP extension. The README suggests it does.
- The csc-tims background artwork, which could not be opened from this session.
- That the old site forwards `/verify/...` to this app, as printed document QR
  codes already rely on.
