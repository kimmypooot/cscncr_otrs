# Participants page, the csc-tims way

Asked for by the user on 2026-12-26: `trainings/{id}/participants` followed the old OTRS (button row, side panel, one table). It follows csc-tims' roster instead.

- **Tabs** in the training's header, by `?tab=`: Participants, Attendance, By Field Office (HRD only), beside Details, Outputs and Certificates.
- **Participants:** status, receipt, proof and one "Update status" button on the row. The window offers only what that status can become. Payment history comes from the activity log. Bulk actions appear once somebody is ticked; one receipt can cover a group.
- **Attendance:** Present, Late, Absent or Excused, any day up to today, by hand. Stored in `day1..5_status`, where the QR code already writes "Present 08:05 AM".
- **For Verification** is not a stored status: it is Pending with a proof uploaded.
- **Supervisory documents** get a "verified" mark (new columns on our own table).

Different from csc-tims on purpose: NCR's five payment statuses (shared with the live OTRS), no waitlist, no evaluations or scan stations yet, and NCR's emails and Reschedule Date stay. Field offices see only their own people.
