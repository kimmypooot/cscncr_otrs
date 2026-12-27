/** An agency asking for its own training. See AgencyRequestService::present(). */
export interface AgencyRequest {
    id: number;
    agency: string;
    title: string;
    dates: string;
    /** ISO dates. */
    starts: string;
    ends: string;
    venue: string;
    people: number | null;
    status:
        | 'pending'
        | 'review'
        | 'requirements'
        | 'confirmed'
        | 'completed'
        | 'declined'
        | 'cancelled';
    label: string;
    message: string;
    handledBy: string | null;
    requirements: string | null;
    confirmed: { dates: string; venue: string } | null;
    amount: string | null;
    reason: string | null;
    asked: string;
    /** Documents the agency still has to send. Only filled while confirmed. */
    missing: string[];
    files: { id: number; label: string; name: string; at: string }[];
}

/** What only HRD is told. */
export interface HrdAgencyRequest extends AgencyRequest {
    name: string;
    email: string;
    ordTold: string | null;
    trainingAdded: boolean;
}
