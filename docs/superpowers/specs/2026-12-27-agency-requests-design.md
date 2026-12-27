# Agency training requests: design

**Date:** 2026-12-27. **Status:** approved by the user. **Branch:** `agency-requests`. Adapted from csc-tims.

## What people see

- **Someone with a participant account** asks on behalf of their agency, from a link on Find a Training: title, dates, venue, number of people, and the letter of request. The same page shows each request, its documents and what to do next.
- **Training requests** (sidebar, HRD only) in three lists: waiting for HRD, waiting for the agency, closed. The number beside the link counts those waiting for HRD.

## Steps

1. **Pending.** HRD reads the letter and takes the request, entering the name of whoever will handle it.
2. **Under HRD Review.** HRD sends the response letter, the requirements and, if needed, a form to sign.
3. **Requirements Sent.** The agency returns the signed form with the agreed dates and venue.
4. **Confirmed.** HRD adds the training in Manage Trainings and marks it as added. After the training the agency sends the certificate of actual duties rendered, signed attendance sheet and proof of payment, one at a time. A list of participants is optional.
5. **Completed.** HRD checks the payment and closes it.

## Rules

- HRD can decline at any step before Completed, with a reason. The agency can cancel until it confirms.
- HRD can record once that the Regional Director's office was told. OTRS does not email them.
- The agreed dates and venue are kept beside the ones asked for.
- A newer document of the same kind is kept beside the earlier one. Nothing is deleted.
- The agency is emailed when HRD takes, answers, completes or declines a request.
- Only the account that asked, and HRD, can open a request or its documents.

## Differences from csc-tims

- HRD shares one account in OTRS, so the handler's name is typed.
- A confirmed request leaves HRD's list once the training is added, and returns when the documents are complete. In csc-tims it stays there throughout.

## Approaches

- **A. Two new tables, the request and its documents. Chosen.** The activity log keeps who did what.
- **B. A draft training the agency fills in.** It would put requests that may never happen among the real trainings.

## Not included

Creating the training from the request, returning a document to the agency for correction, a rejection letter, emailing HRD about new requests.
