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

self.addEventListener('push', event => {
    event.waitUntil((async () => {
        let data;
        try { data = event.data?.json() || {}; } catch { data = {}; }
        const destination = new URL(data.url || '/notifications', self.location.origin);
        const url = destination.origin === self.location.origin ? destination.href : new URL('/notifications', self.location.origin).href;
        await self.registration.showNotification(data.title || 'AgroNAT', {
            body: data.body || 'You have a new update.', icon: '/icons/icon-192.png', badge: '/icons/icon-192.png',
            tag: data.tag || 'agronat-update', data: { url },
        });
        if (self.navigator?.setAppBadge && Number.isInteger(data.unread)) {
            try { await (data.unread ? self.navigator.setAppBadge(data.unread) : self.navigator.clearAppBadge()); } catch {}
        }
        const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        clients.forEach(client => client.postMessage({ type: 'AGRONAT_NOTIFICATION', notification: { title: data.title || 'AgroNAT', body: data.body || 'You have a new update.', url } }));
    })());
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil((async () => {
        const destination = new URL(event.notification.data?.url || '/notifications', self.location.origin);
        const url = destination.origin === self.location.origin ? destination.href : new URL('/notifications', self.location.origin).href;
        const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const existing = clients.find(client => client.url === url);
        if (existing) return existing.focus();
        return self.clients.openWindow(url);
    })());
});
