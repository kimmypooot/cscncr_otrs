# New look for OTRS

Approved 26 December 2026 from a clickable mockup of every page.

## Why

Participants and staff should understand OTRS without a help page. Each page
says what is happening, who acts next, and offers the one action that matters.

## What was approved

- The look: CSC seal blue, flag yellow for the one main action, sun rays, large
  dates, Poppins with the weights and sizes OTRS already uses, content up to
  1360px wide, light and dark.
- **Public:** the number of slots left may be shown.
- **Participant:** four links always in view (My Trainings, Find a Training,
  Certificates, My Account) and a visible Log out. On a phone the four links sit
  along the bottom. One "next step" at the top of My Trainings. The bank details
  stay there until the participant has paid. The QR code is a small strip that
  opens large.
- **Staff:** a roomy sidebar with System folded; a home page that starts with
  "What do you want to do?" and "Waiting for you"; one training's Details,
  Participants and Certificates as three tabs; a payment panel beside the list.
- Certificate artwork, office address and the Regional Director's details are
  supplied later by the project owner, on the server, never in this repository.

The mockup source is kept outside Git in `newlook/` in the main checkout. It is
the reference for layout and wording. Where it and this document disagree, this
document wins.

## Where the real system differs from the mockup

| Mockup                          | Build                                                                             |
| ------------------------------- | --------------------------------------------------------------------------------- |
| Type a verification code        | Left out. Codes are 64 characters and only scanned. The page says how to scan.    |
| "8 of 60 slots left" with a bar | "8 slots left". `trainings.slots` already holds what remains; no total is stored. |
| Three payment statuses          | All five: Paid, Pending, Promissory Note, Cancelled, Not Qualified.               |
| A page for recording attendance | Attendance still opens by scanning. The home page shortcut explains how.          |
| My settings as one page         | Stays two pages, Password and Appearance.                                         |
| Receipt upload without consent  | The existing consent tick box stays.                                              |
| Fewer buttons on some lists     | Every function a page has today stays.                                            |

## Goals

- Every existing page in the new look, on computer and phone, in light and dark.
- No function, permission, rule, URL in an email, or audit entry is lost.

## Not included

Notification bell, Add to calendar, global staff search, typed verification
codes, new database tables, email designs, IMIS, refunds, evaluations.

## Rules for the wording

Sentence case, plain verbs, short sentences. A button and its confirmation use
the same word. The three registration agreements, the privacy notice and the
consent texts are legal wording and are not changed.

## What each registration tells the participant

The server decides the state; the page only words it.

| State           | When                                     | Sentence                                                                                                                                                                                                                 |
| --------------- | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `cancelled`     | Status is Cancelled                      | This registration was cancelled.                                                                                                                                                                                         |
| `not_qualified` | Status is Not Qualified                  | This registration was not accepted. Please contact HRD if you have questions.                                                                                                                                            |
| `completed`     | Paid or free, and marked Completed       | You completed this training.                                                                                                                                                                                             |
| `ready`         | Paid or free, and not over yet           | Face to face: Your slot is confirmed. Go to {venue} and show your QR code. Online: You're registered. HRD will email your online link before the training. Otherwise: You're registered. HRD will email you how to join. |
| `ended`         | Paid or free, over, not marked Completed | This training has ended. HRD has not recorded your completion yet.                                                                                                                                                       |
| `checking`      | Not paid, receipt uploaded               | We are checking your receipt. You don't need to do anything.                                                                                                                                                             |
| `pay`           | Not paid, no receipt, uploads open       | Your slot is reserved. Pay and upload your receipt to confirm it.                                                                                                                                                        |
| `contact`       | Not paid, no receipt, uploads closed     | Receipts are no longer accepted here for this training. Please contact HRD.                                                                                                                                              |

"Free" means what it means for certificates today: the fee reads "Free".
A promissory note is not payment.

The next step is the first of: `pay`, `contact`, `ready`, `checking`; the
earliest training first within each. With none, the page offers Find a Training.

## Approaches considered

1. **Restyle the existing pages in place on one branch (chosen).** Keeps every
   URL, rule and test; released once, so nobody sees half of each look.
2. Release page by page. Smaller releases, but two looks side by side for weeks.
3. Rebuild from the mockup files. Fastest to look right, but loses the functions
   the mockup leaves out.

## Release

No database change. Built on `new-look`, on top of the certificates and small
fixes branches, which are merged first. Merging and going live are asked for
separately.
