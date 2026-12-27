# Mailed receipts: design

**Date:** 2026-12-27. **Status:** approved by the user. **Branch:** `mailed-receipts`. Adapted from csc-tims.

## What people see

- **Participants** who are paid and have an official receipt ask in My Trainings to have it sent by courier. They pay the courier fee by GCash first, then give the delivery address, a mobile number and the proof of payment. The step it is at shows there, with the courier and tracking number once shipped, and each change is emailed.
- **Mailed receipts** (sidebar, HRD only) with the number still to be checked: open requests first, oldest on top, with the address and the proof.
- **Courier fee settings**, on the same page: GCash number, account name, courier fee, instructions.

## Rules

- Steps, one at a time and never back: Payment Verification, Payment Verified, Preparing, Ready for Shipment, Shipped, Delivered. HRD can decline at any step before Delivered, with a reason.
- Shipped needs the courier and the tracking number.
- The participant can cancel until HRD has confirmed the courier fee.
- One request at a time for each registration, and none after a delivery. After a declined or cancelled one, the participant can ask again.
- Participants cannot ask until HRD fills in the GCash number, account name and courier fee. Emptying them stops new requests; those under way go on.
- A request keeps the fee of the day it was made.
- Two people on the same request: the second is told it has already moved.
- Addresses are never written to the activity log or emails.

## Difference from csc-tims

There, only people outside the region can ask. OTRS keeps addresses as plain text and cannot tell, so any paid participant can.

## Approaches

- **A. Two new tables, the request and its steps, the same way refunds work. Chosen.** HRD learns one way of working. The settings are rows in `system_settings`, as the certificate signatory is.
- **B. One table and one page for refunds and mailed receipts.** They share steps in form only; the fields, rules and people waiting differ.

## Not included

Asking before paying the courier fee, correcting a tracking number, returning a courier fee, exporting.
