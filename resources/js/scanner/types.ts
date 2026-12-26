export interface Person {
    id: number;
    name: string;
    agency: string | null;
    status: string;
    /** SHA-256 of each QR code this person may show. */
    codes: string[];
    /** One entry per training day: the time OTRS holds, e.g. "08:05 AM". */
    days: (string | null)[];
}

export interface Roster {
    training: { id: number; name: string; venue: string | null };
    days: { day: number; date: string; label: string }[];
    /** Set when the link shows one office's participants only. */
    office: string | null;
    expires_at: string;
    /** The server's clock when it answered. */
    now: string;
    people: Person[];
}

export interface Scan {
    id: string;
    training: number;
    practice: boolean;
    participant: number;
    name: string;
    day: number;
    time: string;
    /** When it happened, by this phone's clock. */
    at: string;
    state: 'waiting' | 'sent' | 'refused';
    message?: string | null;
}

export type Verdict =
    | { kind: 'invalid' | 'not-listed' }
    | { kind: 'wrong-day'; people: Person[] }
    | { kind: 'already'; person: Person; time: string }
    | { kind: 'present'; person: Person; time: string }
    /** Several people share this QR code, or one was picked by name: ask first. */
    | { kind: 'choose'; people: Person[]; byName: boolean };
