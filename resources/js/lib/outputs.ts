/** One training day's output. See TrainingOutputService::days(). */
export interface OutputDay {
    day: number;
    date: string;
    open: boolean;
    state: 'missing' | 'review' | 'approved' | 'returned';
    remark: string | null;
    name: string | null;
    /** Identifies the file that was looked at. */
    file: string | null;
}

export const OUTPUT_BADGES = {
    missing: 'outline',
    review: 'info',
    approved: 'success',
    returned: 'warning',
} as const;
