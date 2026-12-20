/*
 * Learnify — retired service worker (2026-10-21).
 *
 * This file used to carry Monetag's Multitag service worker (push-notification ads that could keep arriving after a
 * player left the app) plus a static-asset cache. No page registers a service worker any more, but a browser that
 * installed the old one keeps it until the file changes. Browsers re-check this file when a page in its scope opens
 * (and at least once a day), so this version installs, deletes every cache the old worker made, and unregisters
 * itself. It does not reload any page and it intercepts nothing.
 *
 * If the Monetag dashboard still lists a Multitag / service-worker zone for this site, remove it there: its
 * "installation check" will now (correctly) fail.
 */
self.addEventListener('install', function () { self.skipWaiting(); });

self.addEventListener('activate', function (event) {
    event.waitUntil((async function () {
        try {
            var keys = await caches.keys();
            await Promise.all(keys.map(function (k) { return caches.delete(k); }));
        } catch (e) {}
        try { await self.registration.unregister(); } catch (e) {}
    })());
});
