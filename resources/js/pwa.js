const dialog = document.querySelector('[data-pwa-dialog]');
const banner = document.querySelector('[data-pwa-banner]');
const standalone = window.matchMedia('(display-mode: standalone)');
let installedHere = false;
const installed = () => installedHere || standalone.matches || navigator.standalone === true;
const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const android = /Android/.test(navigator.userAgent);
const device = ios ? 'iphone' : android ? 'android' : 'desktop';
let installEvent, registration, waitingWorker;
let dialogOpener;
let dismissedUntil = 0;
try { dismissedUntil = Number(localStorage.getItem('agronat-install-later')) || 0; } catch {}
function setDevice(value) {
    dialog.querySelectorAll('[data-pwa-device]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.pwaDevice === value)));
    dialog.querySelectorAll('[data-pwa-instructions]').forEach(section => { section.hidden = section.dataset.pwaInstructions !== value; });
}
function syncInstall() {
    document.querySelectorAll('[data-pwa-entry]').forEach(button => { button.hidden = installed(); });
    if (banner) banner.hidden = installed() || device === 'desktop' || Date.now() < dismissedUntil;
    const native = dialog?.querySelector('[data-pwa-install]'); if (native) native.hidden = installed() || !installEvent;
}
function status(message) { const node = dialog.querySelector('[data-pwa-status]'); node.textContent = message; node.hidden = !message; }
document.querySelectorAll('[data-pwa-open]').forEach(button => button.addEventListener('click', () => {
    dialogOpener = button; setDevice(device);
    status(installed() ? 'AgroNAT is already running as an app on this device.' : !window.isSecureContext ? 'Installation needs the company’s secure HTTPS website. Ask your administrator for the staff app link.' : '');
    if (!dialog.open) dialog.showModal();
}));
dialog?.querySelector('[data-pwa-close]').addEventListener('click', () => dialog.close());
dialog?.addEventListener('close', () => { if (!dialogOpener?.hidden) dialogOpener?.focus(); });
dialog?.querySelectorAll('[data-pwa-device]').forEach(button => button.addEventListener('click', () => setDevice(button.dataset.pwaDevice)));
document.querySelector('[data-pwa-dismiss]')?.addEventListener('click', () => {
    dismissedUntil = Date.now() + 7 * 24 * 60 * 60 * 1000;
    try { localStorage.setItem('agronat-install-later', String(dismissedUntil)); } catch {}
    syncInstall();
});
window.addEventListener('beforeinstallprompt', event => { event.preventDefault(); installEvent = event; syncInstall(); });
window.addEventListener('appinstalled', () => { installedHere = true; installEvent = null; dismissedUntil = Number.MAX_SAFE_INTEGER; syncInstall(); status('AgroNAT is installed. Open it from your home screen or app list.'); });
standalone.addEventListener('change', syncInstall);
dialog?.querySelector('[data-pwa-install]').addEventListener('click', async () => {
    if (!installEvent) return;
    const prompt = installEvent; installEvent = null; syncInstall();
    try { await prompt.prompt(); const choice = await prompt.userChoice; status(choice.outcome === 'accepted' ? 'Installation accepted. Look for AgroNAT on your home screen or app list.' : 'You can install later using your browser menu.'); }
    catch { status('Use your browser’s Install app or Add to Home Screen option.'); }
});
syncInstall();

const updateBanner = document.querySelector('[data-pwa-update]');
function showUpdate(worker) { waitingWorker = worker; if (updateBanner) updateBanner.hidden = false; }
if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).then(result => {
        registration = result;
        if (result.waiting) showUpdate(result.waiting);
        result.addEventListener('updatefound', () => {
            const worker = result.installing;
            worker?.addEventListener('statechange', () => { if (worker.state === 'installed' && navigator.serviceWorker.controller) showUpdate(worker); });
        });
        result.update().catch(() => {});
    }).catch(() => {});
    document.addEventListener('visibilitychange', () => { if (!document.hidden) registration?.update().catch(() => {}); });
    window.addEventListener('online', () => registration?.update().catch(() => {}));
}
document.querySelector('[data-pwa-update-later]')?.addEventListener('click', () => { updateBanner.hidden = true; });
document.querySelector('[data-pwa-refresh]')?.addEventListener('click', async event => {
    const button = event.currentTarget; button.disabled = true;
    const pending = [];
    const check = new CustomEvent('agronat:before-update', { cancelable: true, detail: { waitUntil: promise => pending.push(Promise.resolve(promise)) } });
    document.dispatchEvent(check);
    const results = await Promise.allSettled(pending);
    if (check.defaultPrevented || results.some(result => result.status === 'rejected' || result.value === false)) {
        document.querySelector('[data-pwa-update-message]').textContent = 'Finish your form, message or call, and resolve any unsaved changes before refreshing.';
        button.disabled = false; return;
    }
    if (!navigator.onLine) { document.querySelector('[data-pwa-update-message]').textContent = 'Reconnect before refreshing the app.'; button.disabled = false; return; }
    // No automatic reload: the browser's normal unsaved-form protection remains in place.
    if (waitingWorker && waitingWorker.state !== 'activated') {
        const activated = new Promise(resolve => {
            const changed = () => { clearTimeout(timer); resolve(true); };
            const timer = setTimeout(() => { navigator.serviceWorker.removeEventListener('controllerchange', changed); resolve(false); }, 5000);
            navigator.serviceWorker.addEventListener('controllerchange', changed, { once: true });
        });
        waitingWorker.postMessage({ type: 'ACTIVATE_UPDATE' });
        if (!await activated) {
            document.querySelector('[data-pwa-update-message]').textContent = 'The update is still preparing. Please try refreshing again.';
            button.disabled = false; return;
        }
    }
    location.reload();
});
