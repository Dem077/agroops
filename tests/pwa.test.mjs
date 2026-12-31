import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

function worker(fetcher = async () => new Response('live')) {
    const handlers = {};
    const writes = [];
    const deleted = [];
    const assets = new Map([['/offline.html', new Response('public offline page')]]);
    let skipped = 0;
    let claimed = 0;
    const notifications = [], opened = [], focused = [];
    const self = { location: { origin: 'https://staff.example' }, registration: { showNotification: async (title, options) => notifications.push({title, options}) }, AGRO_BUILD_VERSION: 'test-build', addEventListener: (name, fn) => { handlers[name] = fn; }, skipWaiting: async () => { skipped++; }, clients: { claim: async () => { claimed++; }, matchAll: async () => [], openWindow: async url => opened.push(url) } };
    const caches = {
        open: async () => ({ addAll: async files => { writes.push(...files); }, match: async request => assets.get(request.url || request), put: async (request, response) => { writes.push(request.url); assets.set(request.url, response); } }),
        match: async key => assets.get(key),
        keys: async () => ['agronat-public-v1', 'agronat-public-test-build', 'other-app-cache'],
        delete: async key => { deleted.push(key); },
    };
    runInNewContext(readFileSync(new URL('../public/sw.js', import.meta.url), 'utf8'), { self, caches, location: { origin: 'https://staff.example' }, URL, fetch: fetcher, importScripts: path => assert.equal(path, '/build/pwa-version.js') });
    const request = async (path, mode = 'cors', method = 'GET') => {
        let response;
        handlers.fetch({ request: { url: new URL(path, 'https://staff.example').href, mode, method }, respondWith: value => { response = value; } });
        return response === undefined ? undefined : await response;
    };
    return { self, notifications, opened, focused, handlers, request, writes, deleted, skipped: () => skipped, claimed: () => claimed };
}

test('private APIs, files, external requests and writes never enter the offline cache', async () => {
    const app = worker();
    for (const path of ['/messages/1', '/staff', '/notifications/count', '/profiles/1/avatar', '/attachments/1', 'https://elsewhere.example/build/assets/app-abc.js']) assert.equal(await app.request(path), undefined);
    assert.equal(await app.request('/boards/2026-12-29/sales', 'cors', 'POST'), undefined);
    assert.deepEqual(app.writes, []);
});

test('online private navigations use the network without writing their response to cache', async () => {
    const app = worker(async () => new Response('private staff page'));
    assert.equal(await (await app.request('/staff', 'navigate')).text(), 'private staff page');
    assert.deepEqual(app.writes, []);
});

test('offline navigation returns only the public fallback while hashed assets can be cached', async () => {
    const offline = worker(async () => { throw new Error('offline'); });
    assert.equal(await (await offline.request('/messages/1', 'navigate')).text(), 'public offline page');
    assert.deepEqual(offline.writes, []);
    const online = worker();
    assert.equal(await (await online.request('/build/assets/app-abc123.js')).text(), 'live');
    assert.deepEqual(online.writes, ['https://staff.example/build/assets/app-abc123.js']);
});

test('worker updates wait for approval and activation cleans only old AgroNAT caches', async () => {
    const app = worker(); let pending;
    await app.handlers.install({ waitUntil: value => { pending = value; } }); await pending;
    assert.equal(app.skipped(), 0);
    assert.ok(app.writes.includes('/offline.html'));
    app.handlers.message({ data: { type: 'ACTIVATE_UPDATE' }, waitUntil: value => { pending = value; } }); await pending;
    assert.equal(app.skipped(), 1);
    app.handlers.activate({ waitUntil: value => { pending = value; } }); await pending;
    assert.deepEqual(app.deleted, ['agronat-public-v1']); assert.equal(app.claimed(), 1);
});

function installUi({ iphone = false, standaloneMode = false } = {}) {
    class Element extends EventTarget {
        hidden = false; open = false; disabled = false; textContent = ''; attrs = {}; dataset = {};
        setAttribute(key, value) { this.attrs[key] = value; }
        showModal() { this.open = true; }
        close() { this.open = false; this.dispatchEvent(new Event('close')); }
        focus() {}
    }
    const element = () => new Element();
    const dialog = element(), banner = element(), entry = element(), open = element(), close = element(), install = element(), status = element(), dismiss = element(), refresh = element(), later = element(), update = element(), updateMessage = element();
    const devices = ['iphone', 'android', 'desktop'].map(value => Object.assign(element(), { dataset: { pwaDevice: value } }));
    const instructions = devices.map(button => Object.assign(element(), { dataset: { pwaInstructions: button.dataset.pwaDevice } }));
    dialog.querySelector = selector => ({ '[data-pwa-install]': install, '[data-pwa-close]': close, '[data-pwa-status]': status })[selector];
    dialog.querySelectorAll = selector => selector === '[data-pwa-device]' ? devices : instructions;
    const document = new EventTarget();
    document.querySelector = selector => ({ '[data-pwa-dialog]': dialog, '[data-pwa-banner]': banner, '[data-pwa-dismiss]': dismiss, '[data-pwa-update]': update, '[data-pwa-refresh]': refresh, '[data-pwa-update-later]': later, '[data-pwa-update-message]': updateMessage })[selector];
    document.querySelectorAll = selector => selector === '[data-pwa-entry]' ? [entry] : selector === '[data-pwa-open]' ? [open] : [];
    const window = new EventTarget(); const media = Object.assign(new EventTarget(), { matches: standaloneMode });
    window.matchMedia = () => media; window.isSecureContext = true;
    const storage = new Map(); let reloaded = false;
    const location = { reload: () => { reloaded = true; } };
    runInNewContext(readFileSync(new URL('../resources/js/pwa.js', import.meta.url), 'utf8'), {
        window, document, location, navigator: { userAgent: iphone ? 'iPhone' : 'Android', platform: iphone ? 'iPhone' : 'Linux', maxTouchPoints: 5, onLine: true },
        localStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) }, CustomEvent, setTimeout, clearTimeout,
    });
    return { window, document, dialog, banner, entry, open, install, status, dismiss, refresh, devices, instructions, storage, reloaded: () => reloaded };
}

test('iPhone gets home-screen guidance and installed standalone apps hide install entry points', () => {
    const ui = installUi({ iphone: true }); ui.open.dispatchEvent(new Event('click'));
    assert.equal(ui.dialog.open, true); assert.equal(ui.devices[0].attrs['aria-pressed'], 'true'); assert.equal(ui.instructions[0].hidden, false); assert.equal(ui.install.hidden, true);
    const app = installUi({ standaloneMode: true }); assert.equal(app.banner.hidden, true); assert.equal(app.entry.hidden, true);
});

test('Android uses a deferred browser prompt, permits dismissal and hides install controls after installation', async () => {
    const ui = installUi(); let prompted = 0;
    const event = Object.assign(new Event('beforeinstallprompt', { cancelable: true }), { prompt: async () => { prompted++; }, userChoice: Promise.resolve({ outcome: 'accepted' }) });
    ui.window.dispatchEvent(event); assert.equal(event.defaultPrevented, true); assert.equal(ui.install.hidden, false);
    ui.install.dispatchEvent(new Event('click')); await new Promise(setImmediate); assert.equal(prompted, 1);
    ui.window.dispatchEvent(new Event('appinstalled')); assert.equal(ui.banner.hidden, true); assert.equal(ui.entry.hidden, true);
    const later = installUi(); later.dismiss.dispatchEvent(new Event('click')); assert.equal(later.banner.hidden, true); assert.ok(Number(later.storage.get('agronat-install-later')) > Date.now());
});

test('the update action honors cancelled draft checks and failed pending saves without reloading', async () => {
    const ui = installUi(); ui.document.addEventListener('agronat:before-update', event => event.preventDefault());
    ui.refresh.dispatchEvent(new Event('click')); await new Promise(setImmediate);
    assert.equal(ui.reloaded(), false); assert.equal(ui.refresh.disabled, false); assert.match(ui.status.textContent, /^$/);
    const failed = installUi(); failed.document.addEventListener('agronat:before-update', event => event.detail.waitUntil(Promise.resolve(false)));
    failed.refresh.dispatchEvent(new Event('click')); await new Promise(setImmediate); assert.equal(failed.reloaded(), false);
});


test('push displays a device notification and confines notification links to the app origin', async () => {
    const app = worker(); let pending;
    app.handlers.push({ data: { json: () => ({title:'Colleague',body:'New message',tag:'fixture',url:'https://attacker.example/steal'}) }, waitUntil: value => { pending=value; } });
    await pending;
    assert.equal(app.notifications.length,1);
    assert.equal(app.notifications[0].options.data.url,'https://staff.example/notifications');
    assert.equal(app.notifications[0].options.body,'New message');
    app.handlers.notificationclick({notification:{data:{url:'https://attacker.example/steal'},close(){}},waitUntil:value=>{pending=value;}});
    await pending;
    assert.deepEqual(app.opened,['https://staff.example/notifications']);
    assert.deepEqual(app.writes,[]);
});

test('notification clicks focus an existing destination and malformed pushes still show an alert', async () => {
    const app = worker(); let pending;
    app.self.clients.matchAll=async()=>[{url:'https://staff.example/notifications',focus:async()=>app.focused.push(true),postMessage(){}}];
    app.handlers.notificationclick({notification:{data:{url:'/notifications'},close(){}},waitUntil:value=>{pending=value;}});
    await pending;
    assert.deepEqual(app.focused,[true]); assert.deepEqual(app.opened,[]);
    app.handlers.push({data:{json(){throw new Error('Malformed');}},waitUntil:value=>{pending=value;}});
    await pending;
    assert.equal(app.notifications[0].title,'AgroNAT');
});
