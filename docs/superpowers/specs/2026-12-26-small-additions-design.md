# Small additions from csc-tims: design

**Date:** 2026-12-26. **Status:** waiting for approval. **Branch:** `small-additions`, on top of `new-look`.

## Why

Five things csc-tims does that OTRS does not, chosen because each is small and
answers a daily need: participants learn that a payment was accepted, can ask to
withdraw, HRD can look up who changed what, the money report counts the PRIME-HRM
discount, and other websites cannot show our pages inside theirs.

## 1. Email about a payment

| When staff                    | The participant is emailed                                                                                   |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Change the status **to Paid** | Your payment is confirmed, the OR number if there is one, the training and dates, and a link to My Trainings |
| Delete a receipt              | Your receipt was not accepted, the reason staff typed, and a link to upload another                          |

- The delete box gets a **Reason** field. It is required and goes in the email and the activity log.
- No email when nothing changed, for a training that is over, or when there is no email address. Correcting old records must not write to people.
- The email is sent after the page answers, so saving stays quick. If it fails, the payment is still saved and the failure is logged.
- Payments recorded in the **old** OTRS send nothing. This starts working for an office once it records payments in the new one.

## 2. Asking to withdraw

**Participant.** An upcoming training that is Pending, Paid or Promissory Note, before its
first day, has a **Withdraw** button. It asks for a reason and says: your slot is kept
until the office decides, and a fee already paid is not returned automatically. While
waiting, the card reads "You asked to withdraw. The office will reply by email."

**Staff.** Home shows how many withdrawals are waiting. The training's participant list
marks them, and the panel shows the reason with **Approve** and **Decline**. Declining
needs a remark. A field office decides for its own participants; HRD for everyone.

**What approving does.** Status becomes Cancelled, the slot goes back to the training, and
the participant is emailed. Declining changes nothing except that the participant is emailed.

**Slots counted once.** Today deleting or transferring a registration gives its slot back.
A withdrawn one has already given it back, so those two actions skip it. If staff change a
withdrawn person back to Paid, Pending or Promissory Note, a slot is taken again, or the
change is refused when the training is full.

**Data.** One new table, `withdrawal_requests`: participant id, reason, status, remark, who
decided and when. No existing table changes.

**Known limit.** The old OTRS does not know this table. If someone deletes a withdrawn
person there, that slot is given back twice.

## 3. Activity log

A page for HRD under System: when, who, what, about whom, and what changed from and to.
Search by name, user or number; filter by kind of action, user and dates; 50 a page. It
reads the `audit_log` table both systems already write to, and changes nothing in it.
The home page's recent activity links to it. Field offices do not see it.

Personal details in a deleted participant's entry (address, birthdate, contact numbers)
are not shown on the page. It names the fields that were recorded.

## 4. PRIME-HRM discount in Collections

Participants marked PRIME-HRM count at **80%** of the fee, in Pending and in Paid, on the
page, the print and the Excel export. The page says how much was taken off in total.

Two limits stay: the fee is the training's fee today, not the fee on the day of payment;
and totals will differ from the old OTRS report, which counts the full fee.

## 5. Browser protection

Every page tells the browser: never show this inside another site, do not guess file
types, do not pass full addresses to other sites, and allow no camera, microphone or
location. On HTTPS it also says to always use HTTPS for this site.

A content policy (which scripts may run) is **not** included. It needs a trial on the
live site first, because a wrong one breaks pages.

## Approaches considered

| Decision                  | Chosen                                       | Not chosen                                                             |
| ------------------------- | -------------------------------------------- | ---------------------------------------------------------------------- |
| Withdrawal                | A request that staff approve, as in csc-tims | Cancelling at once: frees a slot after meals and materials are ordered |
| Where the request is kept | Its own small table                          | A new column on `participants`: that table is shared with the old OTRS |
| Emails                    | Sent right after the page answers            | A queue: the live server cannot run one                                |
| Discount                  | Worked out in the report                     | Saved per payment, as in csc-tims: needs new columns on a shared table |

## Not included

Refunds, reminder emails, undo, and reports by period. They stay on the list from the comparison.

## Checks

Each rule above gets a test first. The ones most likely to go wrong: slots counted twice;
a field office deciding for another office; two staff deciding at the same time; an email
sent for an old record; a participant withdrawing someone else's registration.

## Release

One new table, created before the code goes live. Otherwise the same steps as the other releases.
