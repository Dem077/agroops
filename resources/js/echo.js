import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.staffRealtimeConnected = false;
function connectionStatus(connected) {
    window.staffRealtimeConnected = connected;
    document.querySelectorAll('[data-chat-connection]').forEach(node => { node.textContent = connected ? 'Live' : 'Reconnecting…'; node.classList.toggle('is-online', connected); });
}
const context = document.querySelector('[data-communication]');
let embeddedCallHost = false;
try { embeddedCallHost = window.parent !== window && Boolean(window.parent.agroCallHost); } catch {}
if (!embeddedCallHost && context?.dataset.realtimeEnabled === 'true') {
    window.Pusher = Pusher;
    const echo = new Echo({
        broadcaster: 'reverb',
        key: context.dataset.realtimeKey,
        wsHost: context.dataset.realtimeHost,
        wsPort: Number(context.dataset.realtimePort),
        wssPort: Number(context.dataset.realtimePort),
        forceTLS: context.dataset.realtimeScheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: context.dataset.realtimeAuth,
        auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json' } },
    });
    window.staffEcho = echo;
    echo.private(`staff.${context.dataset.userId}`)
        .subscribed(() => { connectionStatus(true); document.dispatchEvent(new CustomEvent('staff:reconnected')); })
        .listen('.staff.realtime', event => document.dispatchEvent(new CustomEvent('staff:realtime', { detail: event })))
        .error(() => connectionStatus(false));
    ['CallInitiated', 'CallRinging', 'CallAccepted', 'CallRejected', 'CallEnded', 'CallMissed', 'WebRTCOffer', 'WebRTCAnswer', 'IceCandidate'].forEach(name => {
        echo.private(`staff.${context.dataset.userId}`).listen(`.${name}`, data => document.dispatchEvent(new CustomEvent('staff:realtime', { detail: { kind: 'call', event: name, data } })));
    });
    const online = new Set();
    const publishOnline = () => document.dispatchEvent(new CustomEvent('staff:presence', { detail: [...online] }));
    document.addEventListener('staff:refresh-presence', publishOnline);
    echo.join('staff.online')
        .listen('.UserOnline', user => { online.add(Number(user.id)); publishOnline(); })
        .listen('.UserOffline', user => { online.delete(Number(user.id)); publishOnline(); })
        .here(users => { online.clear(); users.forEach(user => online.add(Number(user.id))); publishOnline(); })
        .joining(user => { online.add(Number(user.id)); publishOnline(); })
        .leaving(user => { online.delete(Number(user.id)); publishOnline(); })
        .error(() => connectionStatus(false));
    echo.connector.pusher.connection.bind('state_change', states => {
        if (states.current !== 'connected') connectionStatus(false);
    });
}
