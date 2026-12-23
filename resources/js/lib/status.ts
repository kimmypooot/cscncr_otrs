import type { BadgeVariants } from '@/components/ui/badge';

/** One colour per meaning across payments, programme cycles and documents. */
const VARIANTS: Record<string, BadgeVariants['variant']> = {
    Paid: 'success',
    Pending: 'warning',
    'Promissory Note': 'info',
    'Not Qualified': 'destructive',

    'Ongoing Registration': 'success',
    'Accepting Payments': 'info',
    'Scheduled Until Further Notice': 'warning',

    ACTIVE: 'success',
    DRAFT: 'warning',
    REVOKED: 'destructive',
};

/** Finished or closed states (Completed, Cancelled, ARCHIVED) fall through to neutral. */
export const statusVariant = (status: unknown): BadgeVariants['variant'] =>
    VARIANTS[String(status)] ?? 'neutral';
