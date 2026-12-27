import type { OutputDay } from '@/lib/outputs';
import type { Step } from '@/lib/refunds';

/** One of the participant's own registrations. See MyTrainingsController::present(). */
export interface Registration {
    id: number;
    name: string;
    training: string;
    dates: string | null;
    /** ISO dates. */
    starts: string | null;
    ends: string | null;
    upcoming: boolean;
    /** Decided by App\Support\RegistrationState. */
    state:
        | 'cancelled'
        | 'not_qualified'
        | 'completed'
        | 'ready'
        | 'ended'
        | 'checking'
        | 'pay'
        | 'contact';
    mode: string | null;
    venue: string | null;
    /** Null until HRD adds it, and unless paid, free or on a promissory note. */
    joinLink: string | null;
    /** Null when there is nothing left to attend. */
    googleCalendar: string | null;
    fee: string | null;
    status: string;
    orno: string;
    ordate: string;
    statusTraining: string | null;
    hasProof: boolean;
    canUpload: boolean;
    /** Asked to withdraw; the office has not answered yet. */
    withdrawing: boolean;
    canWithdraw: boolean;
    /** The latest refund request. */
    refund: {
        id: number;
        amount: string;
        label: string;
        history: Step[];
    } | null;
    canRefund: boolean;
    /** The latest request to mail the official receipt. */
    mailedReceipt: {
        id: number;
        address: string;
        courier: string | null;
        tracking: string | null;
        canCancel: boolean;
        history: Step[];
    } | null;
    canMailReceipt: boolean;
    hasCertificate: boolean;
    certificates: { id: number; label: string; number: string | null }[];
    /** One issued before the current formats, kept as a file only. */
    earlierCertificate: boolean;
    /** Null unless the training is face to face. */
    attendance:
        | {
              date: string;
              today: boolean;
              status: string | null;
              time: string | null;
          }[]
        | null;
    /** Null unless outputs are collected from this participant. */
    outputs: OutputDay[] | null;
    /** The days whose speakers this participant can evaluate. */
    evaluations: { day: number; date: string; open: boolean; done: boolean }[];
}

/** Where the courier fee is paid. See App\Support\CourierSettings. */
export interface CourierSettings {
    gcash_number: string;
    account_name: string;
    courier_fee: string;
    instructions: string;
}

/** Still owed something by the participant. */
export const needsProof = (r: Registration) => r.canUpload && !r.hasProof;

export const hasQr = (r: Registration) => r.attendance !== null && r.upcoming;

/** A slot held for this account, or its place on a waitlist. */
export interface SlotRequest {
    id: number;
    /** The training's id. */
    training: number;
    name: string;
    dates: string;
    /** Until when the slot is held; null while waiting. */
    until: string | null;
    /** Whoever reserved it for them; null from a waitlist. */
    by: string | null;
}
