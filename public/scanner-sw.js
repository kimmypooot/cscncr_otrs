/*
 * Lets the attendance scanner open with no internet. Used only by the pages
 * under /scan/. Participants and scans are not here: the page keeps those itself.
 */
const CACHE = 'otrs-scanner-v1';
/** A weak signal can hang for minutes; the saved page opens instead. */
const WAIT_MS = 4000;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) =>
    event.waitUntil(self.clients.claim()),
);

/** The page lists what it is made of, because it was loaded before this file could see it. */
self.addEventListener('message', (event) => {
    const { page, files } = event.data;
    event.waitUntil(
        (async () => {
            const cache = await caches.open(CACHE);
            try {
                for (const url of files) {
                    if (!(await cache.match(url))) await cache.add(url);
                }
                await cache.add(new Request(page, { cache: 'reload' }));
                // Files of older versions.
                for (const request of await cache.keys()) {
                    const path = new URL(request.url).pathname;
                    if (
                        !path.includes('/scan/') &&
                        !files.includes(request.url)
                    ) {
                        await cache.delete(request);
                    }
                }
                event.source.postMessage('saved');
            } catch {
                event.source.postMessage('not-saved');
            }
        })(),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    if (new URL(request.url).origin !== self.location.origin) {
        // The page waits for the font's style sheet before it shows anything.
        if (request.destination === 'style') event.respondWith(font(request));
        return;
    }
    if (request.mode === 'navigate') {
        event.respondWith(page(request));
    } else if (new URL(request.url).pathname.includes('/build/')) {
        // Their names change with their content, so a saved one is never out of date.
        event.respondWith(
            caches.match(request).then((saved) => saved ?? fetch(request)),
        );
    }
});

async function font(request) {
    try {
        return await fetch(request, { signal: AbortSignal.timeout(WAIT_MS) });
    } catch {
        return new Response('', { headers: { 'Content-Type': 'text/css' } });
    }
}

async function page(request) {
    const saved = await caches.match(request, { ignoreSearch: true });
    if (!saved) return fetch(request);

    try {
        const response = await fetch(request, {
            signal: AbortSignal.timeout(WAIT_MS),
        });

        // A server error is no more use at the door than no signal.
        return response.status >= 500 ? saved : response;
    } catch {
        return saved;
    }
}
