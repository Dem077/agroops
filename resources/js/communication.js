const communication = document.querySelector('[data-communication]');
if (communication) {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const base = communication.dataset.callsUrl;
    const dialog = communication.querySelector('[data-call-dialog]');
    const callName = communication.querySelector('[data-call-name]');
    const status = communication.querySelector('[data-call-status]');
    const accept = communication.querySelector('[data-call-accept]');
    const mute = communication.querySelector('[data-call-mute]');
    const end = communication.querySelector('[data-call-end]');
    const remoteAudio = communication.querySelector('[data-call-audio]');
    const play = communication.querySelector('[data-call-play]');
    const toast = communication.querySelector('[data-call-toast]');
    let current = null, peer = null, stream = null, lastSignal = 0;
    let candidates = [], pendingRemote = [], polling = false, starting = false, answering = false, connectedAt = null;
    let toastTimer, pollTimer, callQueued = false;
    const schedulePoll = delay => { clearTimeout(pollTimer); pollTimer = setTimeout(poll, delay); };
    async function api(url, method = 'GET', body = undefined) {
        const response = await fetch(url, { method, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Connection unavailable. Please try again.');
        return result;
    }
    function notice(message) {
        toast.textContent = message; toast.hidden = false; clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { toast.hidden = true; }, 8000);
    }
    async function presence() {
        if (document.hidden && !current && !window.staffRealtimeConnected) return;
        const ids = [...new Set([...document.querySelectorAll('[data-online-dot], [data-online-text], [data-call-user]')].map(node => Number(node.dataset.onlineDot || node.dataset.onlineText || node.dataset.callUser)).filter(Boolean))].slice(0, 250);
        try {
            const result = await api(communication.dataset.presenceUrl, 'POST', { users: ids });
            if (!window.staffRealtimeConnected) applyOnline(result.online);
        } catch {
            document.querySelectorAll('[data-call-user]').forEach(node => { node.disabled = true; node.title = 'Online status unavailable'; });
        }
    }
    function applyOnline(ids) {
        const online = new Set(ids);
        document.querySelectorAll('[data-online-dot]').forEach(node => { node.hidden = !online.has(Number(node.dataset.onlineDot)); });
        document.querySelectorAll('[data-online-text]').forEach(node => { node.textContent = online.has(Number(node.dataset.onlineText)) ? 'Online' : 'Offline'; node.classList.toggle('is-online', online.has(Number(node.dataset.onlineText))); });
        document.querySelectorAll('[data-call-user]').forEach(node => { node.disabled = !online.has(Number(node.dataset.callUser)); node.title = node.disabled ? 'Colleague is offline' : 'Start voice call'; });
    }
    document.addEventListener('staff:presence', event => applyOnline(event.detail));
    document.addEventListener('staff:refresh-presence', () => { if (!window.staffRealtimeConnected) presence(); });
    document.addEventListener('staff:realtime', event => { if (event.detail.kind === 'call') { clearTimeout(pollTimer); poll(); } });
    document.addEventListener('staff:reconnected', () => { presence(); clearTimeout(pollTimer); poll(); });
    function show(call) {
        callName.textContent = call.peer.name;
        communication.querySelector('[data-call-avatar]').textContent = call.peer.name.slice(0, 1);
        accept.hidden = !call.incoming || call.status !== 'ringing' || Boolean(peer);
        mute.hidden = !peer;
        end.textContent = call.incoming && call.status === 'ringing' && !peer ? 'Decline' : 'End call';
        status.textContent = call.incoming && call.status === 'ringing' ? 'Incoming voice call…' : 'Calling…';
        if (!dialog.open) dialog.showModal();
    }
    function clean() {
        if (peer) { peer.onconnectionstatechange = null; peer.close(); }
        stream?.getTracks().forEach(track => track.stop());
        peer = null; stream = null; current = null; lastSignal = 0; candidates = []; pendingRemote = []; connectedAt = null;
        remoteAudio.srcObject = null; play.hidden = true; mute.textContent = 'Mute'; mute.setAttribute('aria-pressed', 'false');
        dialog.close();
    }
    async function finish(action = 'end') {
        const call = current;
        clean();
        if (call) { try { await api(`${base}/${call.id}`, 'PATCH', { action }); } catch { notice('The call has closed on this device.'); } }
    }
    async function microphone() {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || !window.RTCPeerConnection) throw new Error('Voice calls require HTTPS (or localhost) and a browser with microphone support.');
        try { return await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true }, video: false }); }
        catch { throw new Error('Microphone access is needed to make or answer a call. Allow it in your browser and try again.'); }
    }
    async function sendCandidate(candidate) {
        if (!current) { candidates.push(candidate); return; }
        await api(`${base}/${current.id}/signals`, 'POST', { candidate });
    }
    function createPeer() {
        peer = new RTCPeerConnection({ iceServers: JSON.parse(communication.dataset.iceServers || '[]') });
        stream.getTracks().forEach(track => peer.addTrack(track, stream));
        peer.onicecandidate = event => { if (event.candidate) sendCandidate(event.candidate.toJSON()).catch(() => notice('Call connection interrupted. Please try again.')); };
        peer.ontrack = event => { remoteAudio.srcObject = event.streams[0]; remoteAudio.play().catch(() => { play.hidden = false; }); };
        peer.onconnectionstatechange = () => {
            if (!peer) return;
            if (peer.connectionState === 'connected') { connectedAt ||= Date.now(); status.textContent = 'Connected'; }
            if (peer.connectionState === 'disconnected') status.textContent = 'Reconnecting…';
            if (peer.connectionState === 'failed') { notice('Could not connect this call. Calls across networks may require a company TURN relay.'); finish(); }
        };
    }
    async function flushRemote() {
        if (!peer?.remoteDescription) return;
        while (pendingRemote.length) await peer.addIceCandidate(pendingRemote.shift());
    }
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-call-user]');
        if (!button || button.disabled || starting) return;
        if (current) { notice('Finish your current call first.'); return; }
        starting = true; button.disabled = true;
        try {
            stream = await microphone(); createPeer();
            await peer.setLocalDescription(await peer.createOffer());
            current = await api(base, 'POST', { callee_id: Number(button.dataset.callUser), offer: peer.localDescription.toJSON() });
            show(current); mute.hidden = false;
            const queued = candidates; candidates = []; for (const candidate of queued) await sendCandidate(candidate);
        } catch (error) { await finish(); notice(error.message); }
        finally { starting = false; presence(); }
    });
    accept.addEventListener('click', async () => {
        if (!current || answering) return;
        const incoming = current;
        answering = true; accept.disabled = true;
        try {
            stream = await microphone();
            if (current?.id !== incoming.id) { stream.getTracks().forEach(track => track.stop()); stream = null; return; }
            createPeer(); await peer.setRemoteDescription(incoming.offer); await flushRemote();
            await peer.setLocalDescription(await peer.createAnswer());
            const result = await api(`${base}/${incoming.id}`, 'PATCH', { action: 'accept', answer: peer.localDescription.toJSON() });
            if (current?.id === incoming.id) { current = result; accept.hidden = true; mute.hidden = false; end.textContent = 'End call'; status.textContent = 'Connecting…'; }
        } catch (error) { await finish(); notice(error.message); }
        finally { answering = false; accept.disabled = false; }
    });
    end.addEventListener('click', () => finish(current?.incoming && current.status === 'ringing' && !peer ? 'decline' : 'end'));
    mute.addEventListener('click', () => {
        const muted = mute.getAttribute('aria-pressed') !== 'true';
        stream?.getAudioTracks().forEach(track => { track.enabled = !muted; });
        mute.setAttribute('aria-pressed', String(muted)); mute.textContent = muted ? 'Unmute' : 'Mute';
    });
    play.addEventListener('click', () => remoteAudio.play().then(() => { play.hidden = true; }).catch(() => notice('Audio playback was blocked by your browser.')));
    dialog.addEventListener('cancel', event => { event.preventDefault(); end.click(); });
    async function poll() {
        if (polling) { callQueued = true; return; }
        if (starting) { schedulePoll(1000); return; }
        polling = true;
        try {
            if (!current) {
                const result = await api(base);
                if (result.call?.incoming && result.call.status === 'ringing') { current = result.call; show(current); }
            } else {
                const id = current.id;
                const result = await api(`${base}/${id}?after=${lastSignal}`);
                if (current?.id !== id) return;
                if (!['ringing', 'active'].includes(result.status)) { notice(result.status === 'declined' ? 'Call declined.' : 'Call ended.'); clean(); return; }
                if (result.status === 'active' && !peer && !answering) { clean(); return; }
                current = result;
                if (peer && !result.incoming && result.answer && !peer.remoteDescription) await peer.setRemoteDescription(result.answer);
                for (const signal of result.signals) { pendingRemote.push(signal.candidate); lastSignal = signal.id; }
                await flushRemote();
                if (connectedAt) {
                    const seconds = Math.floor((Date.now() - connectedAt) / 1000);
                    status.textContent = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
                } else if (result.status === 'active') status.textContent = 'Connecting…';
            }
        } catch (error) { if (current) status.textContent = 'Connection interrupted. Retrying…'; }
        finally { polling = false; if (callQueued) { callQueued = false; schedulePoll(0); } else schedulePoll(current ? (window.staffRealtimeConnected ? 15000 : 2000) : (window.staffRealtimeConnected ? 30000 : 5000)); }
    }
    window.addEventListener('beforeunload', event => { if (current && peer) { event.preventDefault(); event.returnValue = ''; } });
    window.addEventListener('pagehide', () => {
        if (!current || !peer) return;
        fetch(`${base}/${current.id}`, { method: 'PATCH', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: JSON.stringify({ action: 'end' }) }).catch(() => {});
        stream?.getTracks().forEach(track => track.stop()); peer.close();
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) presence(); });
    setInterval(() => {
        if (!connectedAt || peer?.connectionState !== 'connected') return;
        const seconds = Math.floor((Date.now() - connectedAt) / 1000);
        status.textContent = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
    }, 1000);
    presence(); setInterval(presence, 20000); poll();
}
