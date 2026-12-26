# Offline attendance scanner: design

**Date:** 2026-12-26. **Status:** approved by the user. **Branch:** `offline-scanner`.

## Why

NCR expects more face-to-face trainings. Attendance needs signal and a staff login for every scan
today, and a venue often has neither. Adapted from csc-tims, which has a scanner that works offline.

## What people see

**Staff** open a face-to-face or hybrid training, press **Set up scanner**, name the door if they
like, and get a link (with a QR code to open it) and a 6-digit code, shown once. The page lists the
training's links, when each was last used, and **Turn off**. A link can be for practice.

**The helper** opens the link on any phone, types the code once while there is signal, and the phone
saves the list. From then on it works without internet, even after the browser is closed:

    Supervisory Development Course · Day 1
    [ camera ]
    Bello, Pedro D · Present 8:05 AM · Payment pending
    Here 42 | Not yet 18 | Waiting to send 7

Scans are saved on the phone first and sent when there is signal, with the real time of arrival.

## Rules

- The QR codes participants already have are used, both the permanent one and the older one for each training. The staff page they open stays.
- Unpaid people are marked present and their payment status is shown. Cancelled and Not Qualified are not on the list.
- No Late mark: OTRS trainings have no start time.
- Walk-ins are registered in OTRS first; then the phone updates its list.
- Two people can share an email address and so a QR code: the helper chooses which one.
- By name: search the list, then confirm.
- The first time of arrival saved in OTRS stays, whichever phone sends later.
- A scan counts for the training day it happened on (Manila time), not the day it was sent. Days 1 to 5 only, as now. A time in the future becomes the time of sending.
- A link sees and marks only what its creator may: a field office's link has only its own participants. HRD can turn off any link; an office can turn off its own office's.
- A link works until 7 days after the training ends, so a late phone can still send.
- Turned off or expired: the phone deletes its list at its next contact. Unsent scans stay, and a new link for the same training on that phone sends them.
- The list on the phone holds name, agency, payment status and attendance. QR codes are kept only as SHA-256 digests.
- Practice links check scans and save nothing.
- The phone warns when its clock is more than 5 minutes wrong.
- Audited: link made, link turned off, and each attendance with the link's name.
- Closing the public site does not close the scanner.

## Approaches

- **A. A page that saves itself on the phone (service worker and IndexedDB), as in csc-tims. Chosen.** Nothing to install, any phone.
- **B. A phone app.** Two stores and two versions to look after.
- **C. Today's page with a queue.** Still needs signal to open each code, and a login for each helper.

## Not included

Admitting walk-ins from the phone, Late, days after the fifth, undo from the phone (staff correct it on the participant's page).

## Before going live

- The new table must exist first. The site must be on https: phones refuse the camera otherwise. It is.
- Try one practice link on an Android phone and an iPhone at the office.
