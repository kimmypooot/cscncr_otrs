/** One step a refund reached. See RefundService::history(). */
export interface RefundStep {
    label: string;
    message: string;
    remark: string | null;
    at: string;
    /** Only HRD is told who. */
    by?: string | null;
}

export const pesos = (amount: string) =>
    '₱' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2 });
