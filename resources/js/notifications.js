const context = document.querySelector('[data-notification-context]');
let refreshing = false, initialized = false;
const seen = new Set();
const storageKey = context ? `agronat-notifications-${context.dataset.userId}` : '';
const controls = [...document.querySelectorAll('[data-enable-notifications]')];
const supported = () => window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window;
const setting = message => document.querySelectorAll('[data-notification-setting-status]').forEach(node => { node.textContent = message; });
const api = async (method, body) => {
    const response = await fetch(context.dataset.subscribeUrl, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify(body) });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || 'Could not update notification settings.');
    return result;
};
function remember() {
    try { sessionStorage.setItem(storageKey, JSON.stringify([...seen].slice(-100))); } catch {}
}
function loadSeen() {
    try { JSON.parse(sessionStorage.getItem(storageKey) || '[]').forEach(id => seen.add(id)); } catch {}
}
function toast(item) {
    const root = document.querySelector('[data-notification-toast]');
    if (!root) return;
    root.querySelector('[data-notification-title]').textContent = item.title;
    root.querySelector('[data-notification-body]').textContent = item.body;
    root.querySelector('[data-notification-open]').href = item.url;
    root.hidden = false;
    clearTimeout(root.dismissTimer);
    root.dismissTimer = setTimeout(() => { root.hidden = true; }, 10000);
}
export async function refreshNotifications() {
    if (!context || refreshing || document.hidden) return;
    refreshing = true;
    try {
        const response = await fetch(context.dataset.feedUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) return;
        const data = await response.json();
        document.querySelectorAll('[data-unread-count]').forEach(node => { node.textContent = data.unread; node.hidden = data.unread === 0; });
        if (navigator.setAppBadge) {
            try { await (data.unread ? navigator.setAppBadge(data.unread) : navigator.clearAppBadge()); } catch {}
        }
        loadSeen();
        const fresh = (data.latest || []).filter(item => !seen.has(item.id));
        if (initialized && fresh.length) toast(fresh[0]);
        (data.latest || []).forEach(item => seen.add(item.id));
        remember(); initialized = true;
    } catch {} finally { refreshing = false; }
}
function enabled(value) { controls.forEach(button => { button.textContent = value ? 'Disable notifications' : 'Enable notifications'; button.dataset.enabled = String(value); }); }
async function syncSubscription() {
    if (!supported() || !context.dataset.publicKey || Notification.permission !== 'granted') return;
    const registration = await navigator.serviceWorker.getRegistration();
    const subscription = await registration?.pushManager.getSubscription();
    if (subscription) { await api('POST', subscription.toJSON()); enabled(true); }
}
if (context) {
    loadSeen();
    controls.forEach(button => button.addEventListener('click', async () => {
        if (!supported()) { setting('Use HTTPS and a supported browser. On iPhone or iPad, install AgroNAT on the Home Screen and enable notifications from the installed app.'); return; }
        if (!context.dataset.publicKey) { setting('Notifications are not configured on the server yet. Ask your administrator to configure Web Push.'); return; }
        button.disabled = true;
        try {
            if (button.dataset.enabled !== 'true') {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') { setting('Notifications are blocked. Allow them in your device or browser settings.'); return; }
            }
            let registrationTimer;
            const registration = await Promise.race([navigator.serviceWorker.ready, new Promise((_, reject) => { registrationTimer = setTimeout(() => reject(new Error('The app notification service is not ready. Reload the app while connected and try again.')), 10000); })]).finally(() => clearTimeout(registrationTimer));
            let subscription = await registration.pushManager.getSubscription();
            if (button.dataset.enabled === 'true') {
                if (subscription) { await api('DELETE', { endpoint: subscription.endpoint }); await subscription.unsubscribe(); }
                enabled(false); setting('Notifications disabled on this device.'); return;
            }
            if (!subscription) {
                const base64 = context.dataset.publicKey.replace(/-/g, '+').replace(/_/g, '/');
                const applicationServerKey = Uint8Array.from(atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '=')), char => char.charCodeAt(0));
                subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey });
            }
            await api('POST', subscription.toJSON()); enabled(true); setting('Notifications enabled on this device.');
        } catch (error) { setting(error.message || 'Could not enable notifications. Try again.'); }
        finally { button.disabled = false; }
    }));
    document.querySelector('[data-notification-dismiss]')?.addEventListener('click', event => { event.target.closest('[data-notification-toast]').hidden = true; });
    document.addEventListener('staff:realtime', event => { if (['notification', 'message', 'conversation'].includes(event.detail.kind)) refreshNotifications(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshNotifications(); });
    window.addEventListener('online', refreshNotifications);
    navigator.serviceWorker?.addEventListener('message', event => { if (event.data?.type === 'AGRONAT_NOTIFICATION') { toast(event.data.notification); refreshNotifications(); } });
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('form[action$="/logout"]') || form.dataset.pushCleanup === 'true') return;
        event.preventDefault(); event.stopImmediatePropagation();
        try {
            let callHost = window.agroCallHost;
            try { callHost ||= window.parent.agroCallHost; } catch {}
            if (callHost?.active()) { await callHost.endForLogout(); form.target = '_top'; }
            const registration = await navigator.serviceWorker?.getRegistration();
            const subscription = await registration?.pushManager.getSubscription();
            if (subscription) {
                const field = document.createElement('input'); field.type = 'hidden'; field.name = 'push_endpoint'; field.value = subscription.endpoint; form.append(field);
                await subscription.unsubscribe();
            }
        } finally { form.dataset.pushCleanup = 'true'; form.requestSubmit(); }
    }, true);
    syncSubscription().catch(() => {}); refreshNotifications(); setInterval(refreshNotifications, 15000);
}
