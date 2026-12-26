# Refunds: design

**Date:** 2026-12-26. **Status:** approved by the user. **Branch:** `refunds`. Adapted from csc-tims.

## What people see

- **Participants** with a cancelled registration that has an official receipt ask for a refund in My Trainings: amount, reason, and the bank account to pay it to. The step it is at shows there, and each change is emailed.
- **Refunds** (sidebar, HRD only) with the number still to be reviewed: open requests first, oldest on top, with the receipt number and the account.

## Rules

- Steps, one at a time and never back: For Review, Processing, Forwarded to MSD, For Release, Refunded. HRD can decline at any step before Refunded, with a reason.
- One request at a time for each registration, and none after a refund. After a declined one, the participant can ask again.
- OTRS does not record the exact amount paid. HRD confirms the amount against the receipt when moving a request out of For Review; it is fixed after that.
- A request is not moved when the registration is no longer cancelled.
- Two people on the same request: the second is told it has already moved.
- Bank account numbers are encrypted in the database and never written to the activity log, emails or the participant's page.
- Changing a paid person to Cancelled keeps their receipt number. It used to be erased, which would have left them unable to ask.

## Approaches

- **A. Two new tables, the request and its steps, as in csc-tims. Chosen.** The steps are the history both sides read.
- **B. The status on the request only, with the history in the activity log.** Participants cannot read that log.

## Not included

Uploading a second proof, refunds for Not Qualified registrations, exporting, asking on a participant's behalf.
