self.options = {
    "domain": "3nbf4.com",
    "zoneId": 11097880
}
self.lary = ""
importScripts('https://3nbf4.com/act/files/service-worker.min.js?r=sw')

const CACHE_NAME = 'waiz-shell-v3';
const APP_SHELL = [
  './',
  './index.php',
  './images/default_profile.jpeg',
  './manifest.webmanifest'
];

function shouldCache(response) {
  return response && response.ok;
}

function cacheResponse(request, response) {
  if (!shouldCache(response)) return response;
  const clone = response.clone();
  caches.open(CACHE_NAME).then(cache => cache.put(request, clone)).catch(() => {});
  return response;
}

function networkFirst(request, fallbackToIndex = false) {
  return fetch(request)
    .then(response => cacheResponse(request, response))
    .catch(() => caches.match(request).then(cached => {
      if (cached) return cached;
      if (fallbackToIndex) {
        return caches.match('./').then(shell => shell || caches.match('./index.php'));
      }
      throw new Error('offline');
    }));
}

function cacheFirst(request) {
  return caches.match(request).then(cached => {
    if (cached) return cached;
    return fetch(request).then(response => cacheResponse(request, response));
  });
}

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => cache.addAll(APP_SHELL)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;

  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin) return;

  if (/_probe\.php$/i.test(url.pathname)) {
    event.respondWith(fetch(event.request, { cache: 'no-store' }));
    return;
  }

  const isShellRequest =
    event.request.mode === 'navigate' ||
    ['document', 'style', 'script'].includes(event.request.destination) ||
    /\.(php|html|css|js|webmanifest)$/i.test(url.pathname);

  if (isShellRequest) {
    event.respondWith(networkFirst(event.request, true));
    return;
  }

  if (['image', 'font'].includes(event.request.destination)) {
    event.respondWith(cacheFirst(event.request));
  }
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const targetUrl = event.notification?.data?.url || './index.php';
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(windowClients => {
      for (const client of windowClients) {
        if ('focus' in client) {
          client.navigate(targetUrl).catch(() => {});
          return client.focus();
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
      return undefined;
    })
  );
});
