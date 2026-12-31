export class CallPeer {
    constructor({ configuration, stream, polite, sendCandidate, sendDescription, onStream, onState, PeerConnection = globalThis.RTCPeerConnection }) {
        this.peer = new PeerConnection(configuration);
        this.polite = polite;
        this.sendDescription = sendDescription;
        this.pending = [];
        this.enabled = false;
        this.makingOffer = false;
        this.settingAnswer = false;
        this.ignoreOffer = false;
        stream.getTracks().forEach(track => this.peer.addTrack(track, stream));
        this.peer.onicecandidate = event => { if (event.candidate) sendCandidate(event.candidate.toJSON()).catch(() => onState('signaling-error')); };
        this.peer.ontrack = event => onStream(event.streams[0] || new MediaStream([event.track]));
        this.peer.onconnectionstatechange = () => onState(this.peer.connectionState);
        this.peer.oniceconnectionstatechange = () => { if (['failed', 'disconnected'].includes(this.peer.iceConnectionState)) onState(this.peer.iceConnectionState); };
        this.peer.onnegotiationneeded = async () => {
            if (!this.enabled || this.peer.signalingState !== 'stable' || this.makingOffer) return;
            try {
                this.makingOffer = true;
                await this.peer.setLocalDescription(await this.peer.createOffer());
                await sendDescription(this.description());
            } catch { onState('signaling-error'); }
            finally { this.makingOffer = false; }
        };
    }
    description() { return this.peer.localDescription.toJSON?.() || { type: this.peer.localDescription.type, sdp: this.peer.localDescription.sdp }; }
    async offer() {
        await this.peer.setLocalDescription(await this.peer.createOffer());
        return this.description();
    }
    async answer(offer) {
        await this.peer.setRemoteDescription(offer);
        await this.flush();
        await this.peer.setLocalDescription(await this.peer.createAnswer());
        return this.description();
    }
    async receiveDescription(description) {
        const ready = !this.makingOffer && (this.peer.signalingState === 'stable' || this.settingAnswer);
        const collision = description.type === 'offer' && !ready;
        this.ignoreOffer = !this.polite && collision;
        if (this.ignoreOffer) return;
        try {
            this.settingAnswer = description.type === 'answer';
            await this.peer.setRemoteDescription(description);
            await this.flush();
            if (description.type === 'offer') {
                await this.peer.setLocalDescription(await this.peer.createAnswer());
                await this.sendDescription(this.description());
            }
        } finally { this.settingAnswer = false; }
    }
    async receiveCandidate(candidate) {
        if (this.ignoreOffer) return;
        if (!this.peer.remoteDescription) { this.pending.push(candidate); return; }
        try { await this.peer.addIceCandidate(candidate); } catch (error) { if (!this.ignoreOffer) throw error; }
    }
    async flush() {
        if (!this.peer.remoteDescription) return;
        while (this.pending.length) await this.peer.addIceCandidate(this.pending.shift());
    }
    restart(configuration) {
        if (!this.enabled || this.peer.signalingState === 'closed') return;
        this.peer.setConfiguration(configuration);
        this.peer.restartIce();
    }
    async replaceCamera(track) {
        const sender = this.peer.getSenders().find(sender => sender.track?.kind === 'video');
        if (!sender) throw new Error('Video was not enabled for this call.');
        await sender.replaceTrack(track);
    }
    async quality() {
        const stats = await this.peer.getStats();
        let pair;
        stats.forEach(report => {
            if (report.type === 'transport' && report.selectedCandidatePairId) pair = stats.get(report.selectedCandidatePairId);
            if (!pair && report.type === 'candidate-pair' && report.state === 'succeeded' && report.nominated) pair = report;
        });
        if (!pair) return null;
        const local = stats.get(pair.localCandidateId), remote = stats.get(pair.remoteCandidateId);
        let received = 0, lost = 0;
        stats.forEach(report => { if (report.type === 'inbound-rtp' && !report.isRemote) { received += report.packetsReceived || 0; lost += Math.max(0, report.packetsLost || 0); } });
        return { relay: local?.candidateType === 'relay' || remote?.candidateType === 'relay', rtt: pair.currentRoundTripTime, loss: received + lost ? lost / (received + lost) : 0 };
    }
    close() {
        this.enabled = false;
        this.peer.onconnectionstatechange = null;
        this.peer.oniceconnectionstatechange = null;
        this.peer.onnegotiationneeded = null;
        this.peer.onicecandidate = null;
        this.peer.close();
    }
}
