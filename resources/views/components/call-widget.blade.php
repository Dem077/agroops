@auth
@if(auth()->user()->approved_at && auth()->user()->active)
<div data-communication data-realtime-enabled="{{ config('broadcasting.default') === 'reverb' ? 'true' : 'false' }}" data-realtime-key="{{ config('broadcasting.connections.reverb.key') }}" data-realtime-host="{{ config('reverb.client.host') ?: request()->getHost() }}" data-realtime-port="{{ config('reverb.client.port') ?: (request()->isSecure() ? 443 : 80) }}" data-realtime-scheme="{{ config('reverb.client.scheme') ?: request()->getScheme() }}" data-realtime-auth="{{ route('broadcasting.auth') }}" data-presence-url="{{ route('communication.presence') }}" data-calls-url="{{ route('calls.index') }}" data-user-id="{{ auth()->id() }}" data-ice-servers="{{ json_encode(config('warehouse.ice_servers')) }}">
    <p class="call-toast" role="status" data-call-toast hidden></p>
    <dialog class="voice-call-dialog" data-call-dialog aria-labelledby="call-name">
        <div class="call-avatar" data-call-avatar>☎</div><p class="call-eyebrow">AgroNAT voice call</p><h2 id="call-name" data-call-name></h2><p data-call-status role="status">Connecting…</p>
        <div class="call-controls"><button type="button" class="call-accept" data-call-accept>Answer</button><button type="button" class="call-mute" data-call-mute hidden aria-pressed="false">Mute</button><button type="button" class="call-end" data-call-end>End call</button></div>
        <button type="button" class="call-play" data-call-play hidden>Tap to hear audio</button><audio data-call-audio autoplay playsinline></audio>
    </dialog>
</div>
@endif
@endauth
