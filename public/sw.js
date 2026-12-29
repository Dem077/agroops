importScripts('/build/pwa-version.js');
const CACHE = `agronat-public-${self.AGRO_BUILD_VERSION}`;
const PUBLIC_FILES = ['/offline.html', '/agro-logo.svg', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/icon-maskable.png'];
self.addEventListener('install', event => { event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(PUBLIC_FILES))); });
self.addEventListener('message', event => { if (event.data?.type === 'ACTIVATE_UPDATE') event.waitUntil(self.skipWaiting()); });
self.addEventListener('activate', event => {
    event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('agronat-public-') && key !== CACHE).map(key => caches.delete(key)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (url.origin !== location.origin || event.request.method !== 'GET') return;
    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(() => caches.match('/offline.html')));
    } else if (PUBLIC_FILES.includes(url.pathname) || /^\/build\/assets\/[\w.-]+\.(css|js)$/.test(url.pathname)) {
        event.respondWith(caches.open(CACHE).then(async cache => {
            const hit = await cache.match(event.request);
            if (hit) return hit;
            const response = await fetch(event.request);
            if (response.ok) await cache.put(event.request, response.clone());
            return response;
        }));
    }
});
