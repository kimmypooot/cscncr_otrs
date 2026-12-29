/**
 * Shapes the server sends to the public pages.
 *
 * These mirror PublicSiteController::presentTraining() exactly. Note what is
 * absent: `status`, the publish gate. Every entry that reaches the client is
 * published by definition, so exposing it would only invite a client-side
 * filter duplicating a decision the server already made.
 */
export interface RegisterEntry {
    id: number;
    name: string;
    description: string | null;
    target: string | null;
    level: string | null;
    mode: string | null;
    location: string | null;
    /** Pre-formatted, e.g. "March 02-05, 2026". Built server-side so one rule governs it. */
    date_range: string;
    start_date: string | null;
    end_date: string | null;
    deadline: string | null;
    deadline_label: string | null;
    /** Null when there is no deadline, or it has already passed. */
    days_until_deadline: number | null;
    registration_closed: boolean;
    /** The deadline has passed, but management still accepts registrations. */
    late_registration: boolean;
    /** Display text, e.g. "₱3,200" or "Free". The column is a VARCHAR, not a number. */
    fee_label: string;
    slots: number | null;
    /** Where the programme is in its own cycle, e.g. "Ongoing Registration". */
    cycle: string | null;
    special_event: string | null;
}

/** Training::heading(). */
export interface TrainingHeading {
    id: number;
    name: string;
    start: string | null;
    end: string | null;
    mode: string | null;
    location: string | null;
    fee: string;
    /** Whether participants upload a file for each day. */
    outputs: boolean;
    /** Has a public page of its own. */
    special: boolean;
}

/** An email staff can send to participants: a built-in one, or a template HRD added. */
export interface StaffEmail {
    key: string;
    name: string;
    /** Payment statuses it may go to; the server enforces the same list. */
    recipients: string[];
}

/** ParticipantController::payment(). */
export interface PersonPayment {
    id: number;
    name: string;
    position: string | null;
    office: string;
    status: string;
    /** The training has no fee, so a held slot reads "Free" and there is nothing to pay. */
    free: boolean;
    orno: string | null;
    ordate: string | null;
    collecting_officer: string | null;
    /** `url` is null when the file is recorded but gone. */
    proof: { url: string | null; image: string | null } | null;
    /** Waiting for the office to answer. */
    withdrawal: { reason: string; at: string } | null;
    officers: string[];
}

export interface Signatory {
    signer: string;
    label: string;
    signs: string[];
    name: string | null;
    title: string | null;
    hasSignature: boolean;
}
