import type { Person, Roster, Scan, Verdict } from './types';

/** What a scanned code means, decided on the phone with no internet. */

const manila = (options: Intl.DateTimeFormatOptions, locale: string) =>
    new Intl.DateTimeFormat(locale, { timeZone: 'Asia/Manila', ...options });
const dateOf = manila(
    { year: 'numeric', month: '2-digit', day: '2-digit' },
    'en-CA',
);
const timeOf = manila(
    { hour: '2-digit', minute: '2-digit', hour12: true },
    'en-US',
);

/** "08:05 AM", as OTRS stores it. */
export const clock = (at: Date) => timeOf.format(at);

/** Both kinds of QR code OTRS gives out are links that end in a 20-character code. */
export function codeFrom(text: string): string | null {
    return (
        /\/attendance\/(?:account\/)?\d+\/([0-9a-f]{20})(?:[/?#]|$)/.exec(
            text.trim(),
        )?.[1] ?? null
    );
}

export async function digest(code: string): Promise<string> {
    const hash = await crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(code),
    );

    return [...new Uint8Array(hash)]
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}

/** A practice is rarely held on a training day, so it stands in on day 1. */
export function dayOn(roster: Roster, at: Date, practice: boolean) {
    const today = dateOf.format(at);

    return (
        roster.days.find((day) => day.date === today) ??
        (practice ? (roster.days[0] ?? null) : null)
    );
}

/** The time this person was marked that day: by OTRS when the list was saved, or by this phone since. */
export function markedAt(
    person: Person,
    scans: Scan[],
    day: number,
): string | null {
    return (
        person.days[day - 1] ??
        scans.find(
            (scan) =>
                scan.participant === person.id &&
                scan.day === day &&
                scan.state !== 'refused',
        )?.time ??
        null
    );
}

export function decide(
    people: Person[],
    roster: Roster,
    scans: Scan[],
    at: Date,
    practice: boolean,
): Verdict {
    const day = dayOn(roster, at, practice);

    if (!people.length) return { kind: 'not-listed' };
    if (!day) return { kind: 'wrong-day', people };
    if (people.length > 1) return { kind: 'choose', people, byName: false };

    const time = markedAt(people[0], scans, day.day);

    return time
        ? { kind: 'already', person: people[0], time }
        : { kind: 'present', person: people[0], time: clock(at) };
}

export async function read(
    text: string,
    roster: Roster,
    scans: Scan[],
    at: Date,
    practice: boolean,
): Promise<Verdict> {
    const code = codeFrom(text);
    if (!code) return { kind: 'invalid' };

    const hash = await digest(code);

    return decide(
        roster.people.filter((person) => person.codes.includes(hash)),
        roster,
        scans,
        at,
        practice,
    );
}
