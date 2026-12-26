# Email templates and email log: design

**Date:** 2026-12-26. **Status:** approved in conversation; built, not merged. **Branch:** `email-templates`, on top of `new-look`.

First of seven features adapted from csc-tims. Order: emails, training outputs, speaker
evaluations, refunds, mailed receipts, agency training requests, offline scanner. Each
later one gets its own design and approval.

## Why

Staff send the same emails again and again. Changing a word needs a programmer, and nobody
can answer "was this participant emailed?"

## What staff see

- **Email templates** (HRD only). Subject and wording of the Acknowledgment Letter, Zoom
  Link and Training Advisory, with a preview. The wording in use stays until HRD changes
  it, and can be restored. HRD can add templates; field offices can send them to their own
  participants.
- **Fill-ins** such as `{first_name}`. A misspelled one is refused on saving.
- **Email log.** Recipient, subject, time, sender, sent or failed. Never the message text or
  a code. A field office sees only its own participants.

## Rules

- Wording is Markdown and is never run as a Blade template, so it cannot execute code.
- Bank details, signature and buttons are fill-ins: templates place them, and only code
  changes them.
- The Zoom template must keep the link. The Zoom fill-ins are refused in other templates.
- An added template may go to any payment status, as the Acknowledgment Letter does.
- "Failed" means our mail server refused it. "Sent" means it accepted it; a message can
  still bounce later.
- Writing the log never stops an email.

## Approaches

1. **Rebuild on OTRS's own emails (chosen).** Same senders, limits and office checks.
2. **Copy the csc-tims code.** Rejected: it is tied to csc-tims accounts, registrations
   and payments, and its log records only emails that were sent, not failures.
3. **Log through the framework's mail events.** Rejected: a badly formed address fails
   before any event, so the commonest failure would be missing. `EmailLog::send()` is used
   instead, and every email must go through it.

## Data

Two new tables, `email_templates` and `email_logs`. No existing table changes. A built-in
template has a row only once it has been edited; restoring it deletes the row.

## Not included

Editing the automatic emails (registration received, certificate, codes, password reset),
attachments on added templates, scheduled sending, bounce tracking, deleting old log rows.

## Release

Run the migration before the code goes live: the participant list reads `email_templates`.
