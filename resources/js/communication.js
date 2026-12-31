import { CallPeer } from './call-peer';

const communication = document.querySelector('[data-communication]');
let parentHost;
try { if (window.parent !== window) parentHost = window.parent.agroCallHost; } catch {}
if (communication && parentHost) {
    communication.hidden = true;
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-call-user]');
        if (button) { event.preventDefault(); parentHost.start(Number(button.dataset.callUser), button.dataset.callType || 'voice'); }
    });
    document.addEventListener('staff:refresh-presence', () => parentHost.presence());
    parentHost.presence();
} else if (communication) {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const base = communication.dataset.callsUrl;
    const node = name => communication.querySelector(`[data-call-${name}]`);
    const dialog = node('dialog'), remoteAudio = node('audio'), remoteVideo = node('remote-video'), localVideo = node('local-video');
    const mini = node('restore'), status = node('status'), quality = node('quality'), toast = node('toast');
    let current = null, connection = null, stream = null, remoteStream = null, lastSignal = 0;
    let ending = false;
    let candidates = [], polling = false, queuedPoll = false, starting = false, answering = false, connectedAt = null;
    let pollTimer, toastTimer, recoveryTimer, configTimer, ringTimer, ringContext, navigationFrame;
    let configuration, restartCount = 0, facingMode = 'user', initialAnswer = false;
    const schedulePoll = delay => { clearTimeout(pollTimer); pollTimer = setTimeout(poll, delay); };
    const documents = () => [document, ...(navigationFrame?.contentDocument ? [navigationFrame.contentDocument] : [])];
    async function api(url, method = 'GET', body) {
        const response = await fetch(url, { method, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const error = new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Connection unavailable. Try again.');
            error.status = response.status; throw error;
        }
        return result;
    }
    function notice(message) {
        toast.textContent = message; toast.hidden = false; clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { toast.hidden = true; }, 10000);
    }
    function applyOnline(ids) {
        const online = new Set(ids.map(Number));
        documents().forEach(doc => {
            doc.querySelectorAll('[data-online-dot]').forEach(item => { item.hidden = !online.has(Number(item.dataset.onlineDot)); });
            doc.querySelectorAll('[data-online-text]').forEach(item => { item.textContent = online.has(Number(item.dataset.onlineText)) ? 'Online' : 'Offline'; item.classList.toggle('is-online', online.has(Number(item.dataset.onlineText))); });
            doc.querySelectorAll('[data-call-user]').forEach(button => {
                button.disabled = false;
                button.title = online.has(Number(button.dataset.callUser)) ? 'Start call' : 'Offline — try calling with app notifications';
            });
        });
    }
    async function presence() {
        const ids = [...new Set(documents().flatMap(doc => [...doc.querySelectorAll('[data-online-dot], [data-online-text], [data-call-user]')].map(item => Number(item.dataset.onlineDot || item.dataset.onlineText || item.dataset.callUser))).filter(Boolean))].slice(0, 250);
        try { const result = await api(communication.dataset.presenceUrl, 'POST', { users: ids }); applyOnline(result.online); }
        catch { documents().forEach(doc => doc.querySelectorAll('[data-call-user]').forEach(button => { button.disabled = false; button.title = 'Check connection and try calling'; })); }
    }
    function stopRinging() { clearInterval(ringTimer); ringTimer = null; }
    function ring() {
        stopRinging();
        const beep = () => {
            if (ringContext?.state !== 'running') return;
            const oscillator = ringContext.createOscillator(), gain = ringContext.createGain();
            oscillator.frequency.value = 440; gain.gain.setValueAtTime(0.07, ringContext.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ringContext.currentTime + 0.65);
            oscillator.connect(gain); gain.connect(ringContext.destination); oscillator.start(); oscillator.stop(ringContext.currentTime + 0.7);
        };
        beep(); ringTimer = setInterval(beep, 2200);
    }
    const unlockAudio = () => {
        try { ringContext ||= new (window.AudioContext || window.webkitAudioContext)(); ringContext.resume().catch(() => {}); } catch {}
    };
    document.addEventListener('pointerdown', unlockAudio, { once: true });
    function show(call) {
        node('name').textContent = call.peer.name;
        node('details').textContent = [call.peer.designation, call.peer.department?.replaceAll('-', ' ')].filter(Boolean).join(' · ');
        const avatar = node('avatar'); avatar.replaceChildren();
        if (call.peer.avatar) { const image = document.createElement('img'); image.src = call.peer.avatar; image.alt = ''; avatar.append(image); }
        else avatar.textContent = call.peer.name.slice(0, 1);
        node('kind').textContent = `AgroNAT ${call.call_type} call`;
        node('accept').hidden = !call.incoming || call.status !== 'ringing' || Boolean(connection);
        node('mute').hidden = !connection;
        node('camera').hidden = call.call_type !== 'video' || !connection;
        node('switch').hidden = call.call_type !== 'video' || !connection;
        node('fullscreen').hidden = call.call_type !== 'video' || !connection;
        node('video-stage').hidden = call.call_type !== 'video' || !connection;
        node('end').textContent = call.incoming && call.status === 'ringing' && !connection ? 'Decline' : 'End call';
        dialog.classList.toggle('is-video', call.call_type === 'video');
        status.textContent = call.incoming && call.status === 'ringing' ? `Incoming ${call.call_type} call…` : call.status === 'ringing' ? 'Ringing…' : 'Connecting…';
        mini.hidden = true;
        communication.querySelector('[data-mini-peer]').textContent = call.peer.name;
        if (!dialog.open) dialog.showModal();
    }
    function minimize() {
        if (!current) return;
        dialog.close(); mini.hidden = false;
    }
    function clean() {
        clearTimeout(recoveryTimer); clearTimeout(configTimer); stopRinging();
        connection?.close(); stream?.getTracks().forEach(track => track.stop());
        connection = null; stream = null; remoteStream = null; current = null; lastSignal = 0;
        candidates = []; connectedAt = null; restartCount = 0; initialAnswer = false;
        remoteAudio.srcObject = null; remoteVideo.srcObject = null; localVideo.srcObject = null;
        node('play').hidden = true; node('mute').textContent = 'Mute'; node('mute').setAttribute('aria-pressed', 'false');
        node('camera').textContent = 'Camera off'; node('camera').setAttribute('aria-pressed', 'true');
        mini.hidden = true; dialog.close(); quality.textContent = '';
        dialog.classList.remove('call-fullscreen');
        if (document.fullscreenElement === dialog) document.exitFullscreen?.().catch(() => {});
    }
    function restorePage() {
        if (!navigationFrame) return;
        let destination = navigationFrame.src;
        try { destination = navigationFrame.contentWindow.location.href; } catch {}
        if (destination && destination !== 'about:blank') location.replace(destination);
        else { navigationFrame.remove(); navigationFrame = null; document.body.classList.remove('call-has-frame'); }
    }
    async function finish(action = 'end', restore = true) {
        const call = current;
        ending = true;
        clean();
        if (call) {
            try { await api(`${base}/${call.id}`, 'PATCH', { action }); }
            catch { notice('The call has closed on this device.'); }
        }
        ending = false;
        if (restore) restorePage();
    }
    async function ice() {
        const result = await api(communication.dataset.iceUrl);
        configuration = { iceServers: result.iceServers, iceTransportPolicy: result.iceTransportPolicy };
        node('network-warning').hidden = result.relayConfigured;
        clearTimeout(configTimer);
        configTimer = setTimeout(async () => {
            if (!connection) return;
            try { await ice(); connection?.peer.setConfiguration(configuration); } catch {}
        }, Math.max(60, result.ttl / 2) * 1000);
        return configuration;
    }
    async function media(type) {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || !window.RTCPeerConnection) throw new Error('Calls need HTTPS (or localhost) and microphone/camera support.');
        try { return await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true }, video: type === 'video' ? { facingMode: { ideal: facingMode }, width: { ideal: 640 }, height: { ideal: 480 } } : false }); }
        catch (error) {
            throw new Error(error.name === 'NotFoundError' ? 'No microphone or camera was found on this device.' : type === 'video' ? 'Allow camera and microphone access in your browser to make a video call.' : 'Allow microphone access in your browser to make a voice call.');
        }
    }
    async function sendCandidate(candidate) {
        if (!current) { candidates.push(candidate); return; }
        await api(`${base}/${current.id}/signals`, 'POST', { candidate });
    }
    async function restart() {
        clearTimeout(recoveryTimer);
        if (!current || !connection || current.status !== 'accepted') return;
        if (restartCount >= 3) { notice('Could not reconnect. Check the company TURN server and try again.'); await finish('fail'); return; }
        restartCount++;
        status.textContent = `Reconnecting… (${restartCount}/3)`;
        try { await ice(); connection?.restart(configuration); }
        catch { status.textContent = 'Waiting for the app server…'; }
        recoveryTimer = setTimeout(() => { if (connection?.peer.connectionState !== 'connected') restart(); }, 12000);
    }
    function connectionState(state) {
        if (!current) return;
        if (state === 'connected') { connectedAt ||= Date.now(); restartCount = 0; clearTimeout(recoveryTimer); status.textContent = 'Connected'; }
        if (['disconnected', 'failed', 'signaling-error'].includes(state)) {
            status.textContent = 'Connection interrupted. Reconnecting…';
            clearTimeout(recoveryTimer); recoveryTimer = setTimeout(restart, 2000);
        }
    }
    function createPeer(polite) {
        connection = new CallPeer({ configuration, stream, polite, sendCandidate,
            sendDescription: description => api(`${base}/${current.id}/descriptions`, 'POST', { description }),
            onState: connectionState,
            onStream: incoming => {
                remoteStream = incoming; remoteAudio.srcObject = incoming; remoteVideo.srcObject = incoming; remoteVideo.muted = true;
                remoteAudio.play().catch(() => { node('play').hidden = false; }); remoteVideo.play().catch(() => {});
            },
        });
        localVideo.srcObject = stream; localVideo.play().catch(() => {});
    }
    async function speakers() {
        const select = node('speaker'); select.replaceChildren();
        if (!remoteAudio.setSinkId || !navigator.mediaDevices.enumerateDevices) return;
        try {
            const outputs = (await navigator.mediaDevices.enumerateDevices()).filter(device => device.kind === 'audiooutput');
            outputs.forEach((device, index) => { const option = document.createElement('option'); option.value = device.deviceId; option.textContent = device.label || `Speaker ${index + 1}`; select.append(option); });
            node('speaker-wrap').hidden = outputs.length === 0;
        } catch {}
    }
    async function start(userId, type = 'voice') {
        if (starting || answering || ending) return;
        if (current) { if (!dialog.open) { mini.hidden = true; dialog.showModal(); } notice('Finish your current call first.'); return; }
        starting = true; unlockAudio(); facingMode = 'user';
        try {
            stream = await media(type); await ice(); createPeer(false);
            const offer = await connection.offer();
            current = await api(base, 'POST', { callee_id: userId, call_type: type, offer });
            show(current); node('mute').hidden = false; speakers(); ring();
            const queued = candidates; candidates = []; for (const candidate of queued) await sendCandidate(candidate);
            schedulePoll(250);
        } catch (error) { await finish(); notice(error.message); }
        finally { starting = false; presence(); }
    }
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-call-user]');
        if (button) { event.preventDefault(); start(Number(button.dataset.callUser), button.dataset.callType || 'voice'); }
    });
    node('accept').addEventListener('click', async () => {
        if (!current || answering || connection) return;
        const incoming = current;
        answering = true; node('accept').disabled = true; unlockAudio(); stopRinging();
        try {
            stream = await media(incoming.call_type); await ice();
            if (current?.id !== incoming.id) { stream.getTracks().forEach(track => track.stop()); return; }
            createPeer(true);
            const answer = await connection.answer(incoming.offer);
            current = await api(`${base}/${incoming.id}`, 'PATCH', { action: 'accept', answer });
            connection.enabled = true; show(current); speakers(); schedulePoll(250);
        } catch (error) {
            if (error.status === 409) { clean(); notice('This call was answered or closed on another device.'); }
            else { await finish('fail'); notice(error.message); }
        } finally { answering = false; node('accept').disabled = false; }
    });
    node('end').addEventListener('click', () => finish(current?.incoming && current.status === 'ringing' && !connection ? 'decline' : 'end'));
    node('minimize').addEventListener('click', minimize);
    mini.addEventListener('click', () => { if (current) { mini.hidden = true; dialog.showModal(); } });
    node('mute').addEventListener('click', () => {
        const muted = node('mute').getAttribute('aria-pressed') !== 'true';
        stream?.getAudioTracks().forEach(track => { track.enabled = !muted; });
        node('mute').setAttribute('aria-pressed', String(muted)); node('mute').textContent = muted ? 'Unmute' : 'Mute';
    });
    node('camera').addEventListener('click', () => {
        const enabled = node('camera').getAttribute('aria-pressed') !== 'true';
        stream?.getVideoTracks().forEach(track => { track.enabled = enabled; });
        node('camera').setAttribute('aria-pressed', String(enabled)); node('camera').textContent = enabled ? 'Camera off' : 'Camera on';
    });
    node('switch').addEventListener('click', async () => {
        if (!connection || !stream?.getVideoTracks().length) return;
        node('switch').disabled = true;
        const next = facingMode === 'user' ? 'environment' : 'user';
        let replacement;
        try {
            replacement = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: next } } });
            if (!connection || !stream) { replacement.getTracks().forEach(track => track.stop()); return; }
            const track = replacement.getVideoTracks()[0]; track.enabled = node('camera').getAttribute('aria-pressed') === 'true';
            await connection.replaceCamera(track);
            stream.getVideoTracks().forEach(old => { stream.removeTrack(old); old.stop(); });
            stream.addTrack(track); localVideo.srcObject = stream; facingMode = next;
        } catch { replacement?.getTracks().forEach(track => track.stop()); notice('Could not switch cameras. Your current camera remains selected.'); }
        finally { node('switch').disabled = false; }
    });
    node('fullscreen').addEventListener('click', async () => {
        try { if (document.fullscreenElement) await document.exitFullscreen(); else if (dialog.requestFullscreen) await dialog.requestFullscreen(); else dialog.classList.toggle('call-fullscreen'); } catch { dialog.classList.toggle('call-fullscreen'); }
    });
    node('speaker').addEventListener('change', async () => { try { await remoteAudio.setSinkId(node('speaker').value); } catch { notice('This browser could not switch the audio output.'); } });
    node('play').addEventListener('click', () => remoteAudio.play().then(() => { node('play').hidden = true; }).catch(() => notice('Audio playback is blocked. Check device permissions.')));
    dialog.addEventListener('cancel', event => { event.preventDefault(); minimize(); });
    async function poll() {
        if (polling) { queuedPoll = true; return; }
        if (starting || ending) { schedulePoll(1000); return; }
        polling = true;
        try {
            if (!current) {
                const result = await api(base);
                if (result.call?.incoming && result.call.status === 'ringing') { current = result.call; show(current); ring(); }
            } else {
                const id = current.id;
                const result = await api(`${base}/${id}?after=${lastSignal}`);
                if (current?.id !== id) return;
                if (!['ringing', 'accepted'].includes(result.status)) { notice(result.status === 'rejected' ? 'Call declined.' : result.status === 'missed' ? 'Call was not answered.' : 'Call ended.'); clean(); restorePage(); return; }
                if (result.status === 'accepted' && !connection && !answering) { clean(); return; }
                current = result;
                if (result.status === 'accepted') {
                    stopRinging();
                    if (connection && !result.incoming && result.answer && !initialAnswer) { await connection.receiveDescription(result.answer); initialAnswer = true; connection.enabled = true; }
                    if (connection) connection.enabled = true;
                }
                for (const signal of result.signals) {
                    if (!connection) break;
                    if (signal.type === 'offer' || signal.type === 'answer') await connection.receiveDescription(signal.description);
                    else await connection.receiveCandidate(signal.candidate);
                    lastSignal = signal.id;
                }
                if (result.answered_at && !connectedAt && connection?.peer.connectionState === 'connected') connectedAt = Date.now();
            }
        } catch (error) { if (current) status.textContent = 'Connection interrupted. Retrying…'; }
        finally {
            polling = false;
            if (queuedPoll) { queuedPoll = false; schedulePoll(0); }
            else schedulePoll(current ? (connection?.peer.connectionState === 'connected' && window.staffRealtimeConnected ? 10000 : 1000) : (window.staffRealtimeConnected ? 15000 : 3000));
        }
    }
    function frame() {
        if (navigationFrame) return navigationFrame;
        navigationFrame = document.createElement('iframe'); navigationFrame.className = 'call-navigation-frame'; navigationFrame.name = 'agronat-call-navigation'; navigationFrame.title = 'AgroNAT workspace during your call';
        navigationFrame.allow = 'camera; microphone; autoplay';
        navigationFrame.addEventListener('load', () => {
            try {
                const url = navigationFrame.contentWindow.location.href;
                if (url !== 'about:blank' && new URL(url).origin === location.origin) { history.replaceState(null, '', url); document.title = navigationFrame.contentDocument.title; }
            } catch {}
            presence();
        });
        document.body.append(navigationFrame); document.body.classList.add('call-has-frame');
        return navigationFrame;
    }
    async function navigate(url) {
        const destination = new URL(url, location.href);
        if (destination.origin !== location.origin) return;
        if (window.agroFlushBoard && !await window.agroFlushBoard()) return;
        minimize(); frame().src = destination.href; history.pushState(null, '', destination.href);
    }
    window.agroCallHost = { active: () => Boolean(current), start, presence, navigate, endForLogout: () => finish('end', false) };
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!current || event.defaultPrevented || !link || link.target === '_blank' || link.hasAttribute('download') || link.matches('[data-image-preview]') || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || url.pathname.startsWith('/attachments/') || (url.pathname === location.pathname && url.hash)) return;
        event.preventDefault(); navigate(url.href);
    });
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!current || event.defaultPrevented || form.matches('[data-autosave], [data-message-form]') || form.action.endsWith('/logout')) return;
        minimize(); frame(); form.target = 'agronat-call-navigation';
    });
    window.addEventListener('popstate', () => { if (current && navigationFrame) navigationFrame.src = location.href; });
    document.addEventListener('staff:presence', event => applyOnline(event.detail));
    document.addEventListener('staff:refresh-presence', presence);
    document.addEventListener('staff:realtime', event => {
        if (event.detail.kind === 'call') { clearTimeout(pollTimer); poll(); }
        if (navigationFrame?.contentDocument) navigationFrame.contentDocument.dispatchEvent(new navigationFrame.contentWindow.CustomEvent('staff:realtime', { detail: event.detail }));
    });
    document.addEventListener('staff:reconnected', () => { presence(); clearTimeout(pollTimer); poll(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { presence(); clearTimeout(pollTimer); poll(); } });
    window.addEventListener('online', () => { presence(); poll(); if (connection) restart(); });
    window.addEventListener('offline', () => { if (current) status.textContent = 'Offline — waiting for your connection…'; });
    navigator.connection?.addEventListener('change', () => { if (connection) { clearTimeout(recoveryTimer); recoveryTimer = setTimeout(restart, 1000); } });
    window.addEventListener('beforeunload', event => { if (current && connection) { event.preventDefault(); event.returnValue = ''; } });
    window.addEventListener('pagehide', () => {
        if (!current || !connection) return;
        fetch(`${base}/${current.id}`, { method: 'PATCH', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: JSON.stringify({ action: 'end' }) }).catch(() => {});
        stream?.getTracks().forEach(track => track.stop()); connection.close();
    });
    setInterval(async () => {
        if (!connection || !current) return;
        if (connectedAt) {
            const seconds = Math.floor((Date.now() - connectedAt) / 1000);
            const value = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
            if (connection.peer.connectionState === 'connected') status.textContent = value;
            communication.querySelector('[data-mini-duration]').textContent = value;
        }
        try {
            const result = await connection.quality();
            if (result) quality.textContent = `${result.loss > 0.05 || result.rtt > 0.4 ? 'Poor' : result.rtt > 0.2 ? 'Fair' : 'Good'} connection · ${result.relay ? 'TURN relay' : 'Direct'}${result.rtt === undefined ? '' : ` · ${Math.round(result.rtt * 1000)} ms`}`;
        } catch {}
    }, 2000);
    presence(); setInterval(presence, 20000); poll();
}
