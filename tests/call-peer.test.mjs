import test from 'node:test';
import assert from 'node:assert/strict';
import { CallPeer } from '../resources/js/call-peer.js';

class Peer {
    signalingState = 'stable'; connectionState = 'new'; localDescription = null; remoteDescription = null; added = []; tracks = []; restarts = 0; configuration;
    constructor(configuration) { this.configuration = configuration; }
    addTrack(track) { this.tracks.push({ track, replaceTrack: async replacement => { this.tracks.find(sender => sender.track === track).track = replacement; } }); }
    getSenders() { return this.tracks; }
    async createOffer() { return { type: 'offer', sdp: 'fixture-offer' }; }
    async createAnswer() { return { type: 'answer', sdp: 'fixture-answer' }; }
    async setLocalDescription(description) { this.localDescription = description; this.signalingState = description.type === 'offer' ? 'have-local-offer' : 'stable'; }
    async setRemoteDescription(description) { this.remoteDescription = description; this.signalingState = description.type === 'offer' ? 'have-remote-offer' : 'stable'; }
    async addIceCandidate(candidate) { assert.ok(this.remoteDescription); this.added.push(candidate); }
    setConfiguration(configuration) { this.configuration = configuration; }
    restartIce() { this.restarts++; }
    async getStats() { return new Map([['transport',{type:'transport',selectedCandidatePairId:'pair'}],['pair',{type:'candidate-pair',localCandidateId:'local',remoteCandidateId:'remote',currentRoundTripTime:0.12}],['local',{candidateType:'relay'}],['remote',{candidateType:'host'}],['audio',{type:'inbound-rtp',packetsReceived:98,packetsLost:2}]]); }
    close() { this.signalingState = 'closed'; }
}
function client(polite = false) {
    const sent = [], candidates = [], states = [];
    const audio = {kind:'audio'}, video = {kind:'video'};
    const call = new CallPeer({configuration:{iceServers:[]}, stream:{getTracks:()=>[audio,video]}, polite, sendCandidate:async candidate=>candidates.push(candidate), sendDescription:async description=>sent.push(description), onStream:()=>{}, onState:state=>states.push(state), PeerConnection:Peer});
    return {call,sent,candidates,states};
}
test('candidates received before the offer are buffered and applied after remote description', async () => {
    const {call} = client(true);
    await call.receiveCandidate({candidate:'early'});
    assert.equal(call.peer.added.length,0);
    const answer=await call.answer({type:'offer',sdp:'fixture-offer'});
    assert.equal(answer.type,'answer');
    assert.equal(call.peer.added[0].candidate,'early');
});
test('voice and video use the supplied media tracks and exchange offer/answer descriptions', async () => {
    const a=client(), b=client(true);
    const offer=await a.call.offer();
    const answer=await b.call.answer(offer);
    await a.call.receiveDescription(answer);
    assert.equal(a.call.peer.signalingState,'stable');
    assert.deepEqual(a.call.peer.getSenders().map(sender=>sender.track.kind),['audio','video']);
});
test('perfect negotiation ignores a colliding offer on the impolite peer and accepts it on the polite peer', async () => {
    const a=client(false), b=client(true);
    await a.call.offer(); await b.call.offer();
    await a.call.receiveDescription({type:'offer',sdp:'collision'});
    assert.equal(a.call.peer.remoteDescription,null);
    await a.call.receiveCandidate({candidate:'ignored-generation'});
    assert.equal(a.call.peer.added.length,0);
    await b.call.receiveDescription({type:'offer',sdp:'collision'});
    assert.equal(b.sent[0].type,'answer');
});
test('ICE restarts refresh temporary relay configuration and negotiate through the existing call', async () => {
    const {call,sent}=client();
    call.enabled=true;
    const configuration={iceServers:[{urls:'turn:relay.example',username:'temporary',credential:'temporary'}]};
    call.restart(configuration);
    assert.equal(call.peer.restarts,1); assert.equal(call.peer.configuration,configuration);
    await call.peer.onnegotiationneeded();
    assert.equal(sent[0].type,'offer');
    call.close(); call.restart(configuration); assert.equal(call.peer.restarts,1);
});
test('camera replacement does not create a new connection and quality identifies the relay and packet loss', async () => {
    const {call}=client();
    const replacement={kind:'video',id:'rear-camera'};
    await call.replaceCamera(replacement);
    assert.equal(call.peer.getSenders()[1].track,replacement);
    assert.deepEqual(await call.quality(),{relay:true,rtt:0.12,loss:0.02});
});
