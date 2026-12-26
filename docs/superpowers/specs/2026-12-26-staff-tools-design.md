# Staff tools from csc-tims: design

**Date:** 2026-12-26. **Status:** approved in conversation. **Branch:** `staff-tools`, on top of `new-look`.

## Why

NCR should have what Region VIII has without changing systems: report on a period, remind
people, find anyone quickly, take back a slip, and recover from a bad update.

## What is built

1. **Search.** A box on every staff page finds trainings and participants. Every word typed
   must match. A field office finds only its own participants.
2. **Reminders.** Home shows trainings that start tomorrow (on a Friday or weekend, up to and
   including Monday) with people not yet reminded. One button emails them, 50 at a time.
   Paid and Promissory Note only; for a free training, Pending too. Nobody is reminded twice.
   Cancelled and postponed trainings are left out.
3. **Undo.** For 30 seconds after a payment or completion decision, one person or many. All
   or nothing: refused if any of the records changed since, or a certificate was issued.
   Only the person who decided can undo. Both the decision and the undo stay in the audit log.
4. **Reports.** HRD only: a month, quarter or year. Revenue, the participant breakdown, people
   trained per pillar, participants per training by field office. CSV download. A training
   belongs to the period it starts in. Revenue uses the Collections arithmetic and says so.
   "Trained" means marked Completed; a person is counted once by email address. Trainings
   without a pillar are "Not specified". Cancelled and Not Qualified are not participants.
5. **Restore and settings check.** `otrs:restore` and `otrs:check`, no web button. Restore
   practises on an empty database. On the live one it takes a fresh backup first and asks for
   the database name to be typed. The check exits with an error so an update can stop on it.
6. **Supervisory courses.** HRD marks a course by name, which covers every run of it, past and
   future. A list shows who attended
   which. The salary grade rule (refuse below one grade, ask for a document below another) uses
   NCR's grades, 15 and 18, confirmed on 26 December 2026. "N/A" is never refused. Staff adding someone by
   hand are not stopped.

## Approaches

| Decision    | Chosen                                 | Not chosen                                                              |
| ----------- | -------------------------------------- | ----------------------------------------------------------------------- |
| Reminders   | A button on Home                       | A scheduled job: needs hosting setup, and fails without telling anyone  |
| Undo        | Held in the staff member's own session | A history table: more to keep for 30 seconds of use                     |
| Restore     | Read the dump in PHP                   | The `mysql` program, as csc-tims does: the live server blocks it        |
| Supervisory | Two small new tables                   | New columns on `trainings` and `participants`, shared with the old OTRS |

## Not included

Undo of deletes and transfers, a restore button, restoring uploaded files (backups hold only
the database), reports for field offices, holidays when choosing reminder days.

## Meeting the other branches

`small-additions` changes payments and Collections; `email-templates` changes staff emails.
Undo therefore goes through `ParticipantService`, Reports through the Collections figures, and
the reminder is its own email. When `email-templates` is merged, send it with `EmailLog::send()`.
A "payment confirmed" email that has already left cannot be undone.

## Release

One migration with two new tables, run before the code goes live.
