import type { Roster, Scan } from './types';

/**
 * What the phone remembers: the list of each link, and every scan until OTRS has it.
 * IndexedDB, because it survives a reload, a crash and an empty battery.
 */

export interface SavedRoster extends Roster {
    token: string;
}

let opening: Promise<IDBDatabase> | null = null;

function open(): Promise<IDBDatabase> {
    return (opening ??= new Promise((resolve, reject) => {
        const request = indexedDB.open('otrs-scanner', 1);
        request.onupgradeneeded = () => {
            request.result.createObjectStore('rosters', { keyPath: 'token' });
            request.result.createObjectStore('scans', { keyPath: 'id' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => {
            opening = null;
            reject(request.error ?? new Error('Storage is not available.'));
        };
    }));
}

/** Resolves when the transaction is complete: only then is a scan really saved. */
async function use<T>(
    name: 'rosters' | 'scans',
    mode: IDBTransactionMode,
    work: (store: IDBObjectStore) => IDBRequest<T> | void,
): Promise<T | undefined> {
    const db = await open();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(name, mode);
        const request = work(transaction.objectStore(name));
        const fail = () =>
            reject(transaction.error ?? new Error('Could not save.'));
        transaction.oncomplete = () => resolve(request?.result);
        transaction.onerror = fail;
        transaction.onabort = fail;
    });
}

export const loadRoster = (token: string) =>
    use<SavedRoster | undefined>('rosters', 'readonly', (s) => s.get(token));

export const saveRoster = (roster: SavedRoster) =>
    use('rosters', 'readwrite', (s) => {
        s.put(roster);
    });

export const deleteRoster = (token: string) =>
    use('rosters', 'readwrite', (s) => {
        s.delete(token);
    });

/** Lists of links that have ended have no reason to stay on somebody's phone. */
export async function deleteOldRosters() {
    const all =
        (await use<SavedRoster[]>('rosters', 'readonly', (s) => s.getAll())) ??
        [];
    for (const roster of all) {
        if (new Date(roster.expires_at) < new Date())
            await deleteRoster(roster.token);
    }
}

/** Kept by training, not by link: a new link can send what an old one could not. */
export async function loadScans(
    training: number,
    practice: boolean,
): Promise<Scan[]> {
    const all =
        (await use<Scan[]>('scans', 'readonly', (s) => s.getAll())) ?? [];

    return all
        .filter((s) => s.training === training && s.practice === practice)
        .sort((a, b) => a.at.localeCompare(b.at));
}

export const saveScans = (scans: Scan[]) =>
    use('scans', 'readwrite', (s) => scans.forEach((scan) => s.put(scan)));

export const deleteScans = (scans: Scan[]) =>
    use('scans', 'readwrite', (s) =>
        scans.forEach((scan) => s.delete(scan.id)),
    );
