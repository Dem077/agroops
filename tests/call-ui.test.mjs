import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { CallPeer } from '../resources/js/call-peer.js';

class Element extends EventTarget {
    dataset={}; hidden=false; disabled=false; open=false; textContent=''; children=[]; attrs={}; srcObject=null;
    constructor() { super(); const classes=new Set(); this.classList={toggle:(name,on)=>{ if(on===undefined ? !classes.has(name) : on) classes.add(name); else classes.delete(name); },add:name=>classes.add(name),remove:name=>classes.delete(name),contains:name=>classes.has(name)}; }
    append(...items) { this.children.push(...items); }
    replaceChildren(...items) { this.children=items; }
    setAttribute(key,value) {this.attrs[key]=value;}
    getAttribute(key) {return this.attrs[key] ?? null;}
    showModal() {this.open=true;}
    close() {this.open=false;}
    play() {return Promise.resolve();}
    focus() {}
}
class Peer {
    signalingState='stable'; connectionState='new'; localDescription=null; remoteDescription=null; closed=false;
    addTrack() {}
    async createOffer(){return {type:'offer',sdp:'fixture'};}
    async createAnswer(){return {type:'answer',sdp:'fixture'};}
    async setLocalDescription(value){this.localDescription=value;this.signalingState=value.type==='offer'?'have-local-offer':'stable';}
    async setRemoteDescription(value){this.remoteDescription=value;this.signalingState=value.type==='offer'?'have-remote-offer':'stable';}
    async addIceCandidate(){}
    setConfiguration(){}
    close(){this.closed=true;}
}
function ui({busy=false, denied=false}={}) {
    const nodes=new Map(), requests=[], peers=[], tracks=[], pages=[];
    const root=new Element(); root.dataset={callsUrl:'/calls',iceUrl:'/calls/config',presenceUrl:'/communication/presence'};
    root.querySelector=selector=>{if(!nodes.has(selector))nodes.set(selector,new Element());return nodes.get(selector);};
    const button=new Element();button.dataset.callUser='2';
    const document=new EventTarget(); document.body=new Element(); document.hidden=false;
    document.querySelector=selector=>selector==='[data-communication]'?root:selector==='meta[name="csrf-token"]'?{content:'fixture-token'}:null;
    document.querySelectorAll=selector=>selector.includes('[data-call-user]')?[button]:[];
    document.createElement=()=>new Element();
    const window=new EventTarget();window.parent=window;window.isSecureContext=true;window.RTCPeerConnection=Peer;
    const location={href:'https://staff.example/production',origin:'https://staff.example',pathname:'/production',replace:url=>pages.push(url)};
    const navigator={onLine:true,mediaDevices:{getUserMedia:async options=>{if(denied)throw Object.assign(new Error('Denied'),{name:'NotAllowedError'});const media=[{kind:'audio',stop(){this.stopped=true;}}];if(options.video)media.push({kind:'video',stop(){this.stopped=true;}});tracks.push(...media);return {getTracks:()=>media,getAudioTracks:()=>media.filter(track=>track.kind==='audio'),getVideoTracks:()=>media.filter(track=>track.kind==='video')};},enumerateDevices:async()=>[]}};
    class Client extends CallPeer {constructor(options){super({...options,PeerConnection:Peer});peers.push(this.peer);}}
    const fetcher=async(url,options={})=>{
        requests.push({url,method:options.method||'GET',body:options.body?JSON.parse(options.body):undefined});
        if(url==='/communication/presence')return Response.json({online:[2]});
        if(url==='/calls/config')return Response.json({iceServers:[],ttl:3600,relayConfigured:false,iceTransportPolicy:'all'});
        if(url==='/calls' && options.method==='POST')return busy?Response.json({message:'Colleague busy'},{status:409}):Response.json({id:'fixture-call',call_type:JSON.parse(options.body).call_type,status:'ringing',incoming:false,peer:{id:2,name:'Fixture colleague',department:'production',designation:'Officer'}},{status:201});
        if(url==='/calls/fixture-call' && options.method==='PATCH')return Response.json({status:'ended'});
        return Response.json({call:null});
    };
    const source=readFileSync(new URL('../resources/js/communication.js',import.meta.url),'utf8').replace(/^import .*;\n/m,'');
    runInNewContext(source,{CallPeer:Client,document,window,navigator,location,history:{pushState:(_,__,url)=>pages.push(url),replaceState:()=>{}},URL,fetch:fetcher,setInterval:()=>1,clearInterval(){},setTimeout:()=>1,clearTimeout(){},console});
    return {window,document,nodes,requests,peers,tracks,pages};
}
test('video calling uses camera media, shows video controls and keeps the peer alive during workspace navigation',async()=>{
    const app=ui();
    await app.window.agroCallHost.start(2,'video');
    assert.equal(app.window.agroCallHost.active(),true);
    assert.equal(app.nodes.get('[data-call-dialog]').open,true);
    assert.equal(app.nodes.get('[data-call-video-stage]').hidden,false);
    assert.equal(app.requests.find(request=>request.url==='/calls'&&request.method==='POST').body.call_type,'video');
    await app.window.agroCallHost.navigate('/staff');
    assert.equal(app.document.body.classList.contains('call-has-frame'),true);
    assert.equal(app.peers[0].closed,false);
    assert.equal(app.tracks.some(track=>track.stopped),false);
    assert.equal(app.document.body.children[0].src,'https://staff.example/staff');
    assert.equal(app.nodes.get('[data-call-restore]').hidden,false);
    await app.window.agroCallHost.endForLogout();
    assert.equal(app.peers[0].closed,true);
    assert.ok(app.tracks.every(track=>track.stopped));
});
test('busy responses release media and show the server explanation without leaving a stuck call',async()=>{
    const app=ui({busy:true});
    await app.window.agroCallHost.start(2,'voice');
    assert.equal(app.window.agroCallHost.active(),false);
    assert.ok(app.tracks.every(track=>track.stopped));
    assert.equal(app.nodes.get('[data-call-toast]').textContent,'Colleague busy');
});
test('denied microphone/camera permission never starts a server call',async()=>{
    const app=ui({denied:true});
    await app.window.agroCallHost.start(2,'video');
    assert.equal(app.requests.some(request=>request.url==='/calls'&&request.method==='POST'),false);
    assert.match(app.nodes.get('[data-call-toast]').textContent,/Allow camera and microphone/);
});
