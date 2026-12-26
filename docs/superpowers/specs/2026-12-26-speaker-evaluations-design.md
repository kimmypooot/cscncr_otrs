# Speaker evaluations: design

**Date:** 2026-12-26. **Status:** approved by the user. **Branch:** `speaker-evaluations`. Adapted from csc-tims.

## What people see

- **Speakers** (sidebar, HRD): name, position, organisation; their ratings over all trainings. Switched off, never deleted.
- **Evaluations** (a tab of each training and a sidebar link, HRD): who speaks on which days, the daily QR codes to print or show, how many have answered, averages and comments.
- **Participants** scan the day's code, log in if they need to, and land on that day's form. The same forms are listed in My Trainings.
- **The form:** four statements for each speaker, 1 to 5, all required; a comment for each speaker and four questions about the session, all optional. Sending again replaces the answer.

## Rules

- A speaker on consecutive days is rated once, on the last of them. A gap starts a second rating.
- A form opens on its day (Manila time) and does not close.
- Pending, Paid and Promissory Note can answer, unpaid included. Cancelled and Not Qualified cannot.
- Somebody marked Absent or Excused on all of a speaker's days is not asked about that speaker.
- The QR code is an address, not a key: it holds the training and the day. Who may answer is checked after login, on every opening, so a code printed early stays right when the speakers change.
- Two people sharing an email address choose who is answering.
- Changing the speakers keeps the ratings already given.
- Only HRD reads results. Names are not shown beside answers.
- Issuing certificates only warns about missing evaluations.
- Audited: speakers added, changed, switched off; a training's speakers changed.

## Approaches

- **A. New tables in OTRS, code made from the training and day. Chosen.** Nothing to generate or revoke.
- **B. Stored random codes that can be replaced, as in csc-tims.** One more table and screen, and the code protects nothing: login and the roster do.

## Data

`speakers`, `training_speakers` (topic, days), `evaluations` (one per participant, training and day), `speaker_ratings` (one per evaluation and speaker). New tables only.

## Not included

Reminder emails, contact details of speakers, exporting results, closing dates.
