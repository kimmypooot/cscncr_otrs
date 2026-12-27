/** One step a refund or a mailed receipt reached. See the history() of each service. */
export interface Step {
    label: string;
    message: string;
    remark: string | null;
    at: string;
    /** Only HRD is told who. */
    by?: string | null;
}

export const pesos = (amount: string) =>
    '₱' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2 });
