# Training outputs: design

**Date:** 2026-12-26. **Status:** approved with option A; built, not merged. **Branch:** `training-outputs`, on top of `email-templates`.

## Why

Participants agree when they register that a certificate is issued only after they submit all
their outputs. OTRS has a file slot for each of days 1 to 5 and staff can open what is there, but
participants cannot upload and nobody can record that an output was checked.

## What people see

**HRD** switches on **Collect outputs** for a training, on its new **Outputs** tab. Off by default.
Switching it off hides the uploads and keeps every file and decision.

**Participants**, Paid or Promissory Note (or Pending on a free training), get one line per training day in My Trainings:

```
Training outputs
Day 1, March 2   Approved
Day 2, March 3   Returned: "Page 2 is missing."   [Upload again]
Day 3, March 4   Opens on March 4
```

- A day opens on its date. There is no closing date.
- One file a day: PDF, DOCX, XLSX, PPTX, JPG or PNG, up to 10 MB. Not DOC, XLS, PPT or the macro kinds, which can carry macros.
- They can replace a file until it is approved, and can open their own file.

**Staff** see the Outputs tab once collecting is on: one row a person, one column a day, each
Missing, To review, Approved or Returned, with a filter for To review. Opening a day shows the file
with **Approve** and **Return**. Returning needs a remark. Either decision can be changed later.
Field offices see and review only their own participants.

**Emails.** Returning sends the remark and a link to My Trainings. Approving sends nothing, so a
three-day training does not mean three emails; My Trainings shows it. Sent through `EmailLog::send()`
after the page answers. If it fails, the decision stands and the log shows Failed.

**Certificates.** Issuing for a training that collects outputs lists who has missing or unapproved
ones. It is a warning; HRD can still issue.

## Approaches

- **A. The existing day slots, plus a new table for reviews. Chosen.** Files already collected appear in the same place and no existing table changes. Limited to five days.
- **B. A new table only.** Any number of files, but outputs would be split between two places.

## Data

- `output_trainings`: one row per training that collects outputs (training id unique, who, when).
- `training_outputs`: one row per file handed in: participant id, training id, day, stored path, original file name, status, remark, reviewed by and at, created at.
- The current file's path is also written to `participants.dayN_file`, in the existing folder layout under the private storage. `dayN_status` is **attendance** and is never touched.

**A decision belongs to one file in one training.** The slot is the truth about which file is
current. It takes a decision only from the newest row with the same participant, day, training and
path; otherwise it is To review. So a file put there by another system, a replacement, or a person
transferred to another training never inherits an approval. Rescheduling keeps the decisions.

## Rules

- Uploading and deciding both lock the participant first and check the current state again. Staff decide on the path they were shown: if the participant has just replaced it, the decision is refused and the page asks them to look again.
- The extension and the detected content must both be allowed. The stored name is generated. Files are served only through a page that checks who is asking, with `nosniff` and `private, no-store`. Office files download; PDFs and images open.
- Replaced files stay on disk and in the table.
- Audited: collecting switched on or off, output uploaded or replaced, approved, returned.
- Paid, Promissory Note, the day's date and the training's switch are checked on the server, not only hidden on the page.

## Not included

Deadlines, automatic reminders (HRD can add an email template), scores, bulk download, more than one
file a day, days after the fifth, an email on approval, blocking certificates.

## Checks

Tests for: who may upload and when; each refused file kind; replacing before and after approval;
office scoping on the list, the file and the decision; remark required; a decision on a replaced file
refused; a file from another system and a transfer both read To review; attendance unchanged; the
certificate warning; the email logged. Then a look at each screen in a local demo.

## Before building or going live

- **Open: NCR's old system.** `old-imis` and `otrs-legacy` are both Region VIII's, so how NCR's old OTRS names day files, and whether it still accepts them, is not known. A file it puts in a slot reads To review.
- **Open: the live upload limit.** 10 MB needs `upload_max_filesize` and `post_max_size` to allow it on the live server; lower the limit in the app if not.
- The two tables must exist before the code goes live. Migrating and merging each need a yes.
