import type { Registration } from '@/types/participant';

/** What the participant should know or do. The server decides the state; this only words it. */
export function sentence(r: Registration): string {
    if (r.withdrawing) {
        return 'You asked to withdraw. Your slot is kept until the office replies by email.';
    }

    switch (r.state) {
        case 'cancelled':
            return 'This registration was cancelled.';
        case 'not_qualified':
            return 'This registration was not accepted. Please contact HRD if you have questions.';
        case 'completed':
            return 'You completed this training.';
        case 'ready':
            if (r.attendance) {
                return `Your slot is confirmed. Go to ${r.venue || 'the venue'} and show your QR code.`;
            }

            if (r.joinLink) {
                return "You're registered. Use the Join online button when the training starts.";
            }

            return r.mode === 'Online'
                ? "You're registered. HRD will email your online link before the training."
                : "You're registered. HRD will email you how to join.";
        case 'ended':
            return 'This training has ended. HRD has not recorded your completion yet.';
        case 'checking':
            return "We are checking your receipt. You don't need to do anything.";
        case 'pay':
            return r.upcoming
                ? 'Your slot is reserved. Pay and upload your receipt to confirm it.'
                : 'This training is over, but its fee is not yet paid. Pay and upload your receipt.';
        case 'contact':
            return 'Receipts are no longer accepted here for this training. Please contact HRD.';
    }
}

/** The four steps of a registration and the one it is at; none once it is cancelled or refused. */
export function steps(r: Registration): { names: string[]; at: number } | null {
    if (r.state === 'cancelled' || r.state === 'not_qualified') return null;

    const settled = ['ready', 'ended', 'completed'].includes(r.state);
    const pay = !settled
        ? r.state === 'checking'
            ? 'Checking'
            : 'Pay'
        : r.fee === 'Free'
          ? 'Free'
          : 'Paid';

    return {
        names: ['Registered', pay, 'Attend', 'Certificate'],
        at: r.state === 'completed' ? 3 : settled ? 2 : 1,
    };
}

/** "9 February", from an ISO date. */
export const longDay = (iso: string) => {
    const [year, month, day] = iso.split('-').map(Number);

    return `${day} ${new Date(year, month - 1, day, 12).toLocaleDateString('en-PH', { month: 'long' })}`;
};
