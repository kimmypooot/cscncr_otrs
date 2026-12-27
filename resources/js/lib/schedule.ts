import type { RegisterEntry } from '@/types/otrs';

/*
 * Dates stay as Y-m-d strings and compare as strings, and stepping is done in
 * UTC, so the visitor's own time zone can never shift a training by a day.
 */

/** The weeks of a month (Y-m), Sunday first. Null pads the days of other months. */
export function monthWeeks(month: string): (string | null)[][] {
    const day = new Date(`${month}-01T00:00:00Z`);
    const cells: (string | null)[] = Array(day.getUTCDay()).fill(null);

    for (; day.toISOString().startsWith(month); addDays(day, 1)) {
        cells.push(day.toISOString().slice(0, 10));
    }
    while (cells.length % 7) cells.push(null);

    return Array.from({ length: cells.length / 7 }, (_, i) =>
        cells.slice(i * 7, i * 7 + 7),
    );
}

const addDays = (date: Date, days: number) =>
    date.setUTCDate(date.getUTCDate() + days);

export function shiftDay(iso: string, days: number): string {
    const date = new Date(`${iso}T00:00:00Z`);
    addDays(date, days);

    return date.toISOString().slice(0, 10);
}

export function shiftMonth(month: string, by: number): string {
    const date = new Date(`${month}-01T00:00:00Z`);
    date.setUTCMonth(date.getUTCMonth() + by);

    return date.toISOString().slice(0, 7);
}

/** Whether a training runs on a day (Y-m-d) or in a month (Y-m). */
export function isOn(
    entry: Pick<RegisterEntry, 'start_date' | 'end_date'>,
    when: string,
): boolean {
    if (!entry.start_date) return false;
    const cut = (iso: string) => iso.slice(0, when.length);

    return (
        cut(entry.start_date) <= when &&
        cut(entry.end_date ?? entry.start_date) >= when
    );
}

export const todayInManila = () =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila' }).format(
        new Date(),
    );

type Registrable = Pick<RegisterEntry, 'registration_closed' | 'slots'>;

export const isOpen = (entry: Registrable) =>
    !entry.registration_closed && (entry.slots ?? 0) > 0;

/** The training for the ticket on the home page, from a list with the soonest first. */
export function featured<
    T extends Registrable & Pick<RegisterEntry, 'special_event'>,
>(entries: T[]): T | undefined {
    const open = entries.filter(isOpen);

    return open.find((e) => e.special_event) ?? open[0];
}

/** Red only inside the last week: if every date shouted, none would. */
export const isNear = (entry: RegisterEntry) =>
    entry.days_until_deadline !== null && entry.days_until_deadline <= 7;

export function deadlineText(entry: RegisterEntry): string {
    const days = entry.days_until_deadline;

    if (entry.registration_closed) return 'Registration closed';
    if (entry.late_registration) return 'Late registration accepted';
    if (days === null) return '';
    if (days === 0) return 'Closes today';
    if (days === 1) return 'Closes tomorrow';

    return `Closes in ${days} days`;
}
