@auth
@if(auth()->user()->approved_at && auth()->user()->active)
<div data-communication data-realtime-enabled="{{ config('broadcasting.default') === 'reverb' ? 'true' : 'false' }}" data-realtime-key="{{ config('broadcasting.connections.reverb.key') }}" data-realtime-host="{{ config('reverb.client.host') ?: request()->getHost() }}" data-realtime-port="{{ config('reverb.client.port') ?: (request()->isSecure() ? 443 : 80) }}" data-realtime-scheme="{{ config('reverb.client.scheme') ?: request()->getScheme() }}" data-realtime-auth="{{ route('broadcasting.auth') }}" data-presence-url="{{ route('communication.presence') }}" data-calls-url="{{ route('calls.index') }}" data-ice-url="{{ route('calls.config') }}" data-user-id="{{ auth()->id() }}">
    <p class="call-toast" role="status" data-call-toast hidden></p>
    <button type="button" class="call-mini" data-call-restore hidden><span data-mini-peer>Active call</span><span data-mini-duration>00:00</span><strong>Open call</strong></button>
    <dialog class="voice-call-dialog" data-call-dialog aria-labelledby="call-name">
        <header class="call-window-heading"><span data-call-kind>AgroNAT voice call</span><button type="button" data-call-minimize aria-label="Minimize call">−</button></header>
        <div class="call-avatar" data-call-avatar>☎</div><h2 id="call-name" data-call-name></h2><p data-call-details></p><p data-call-status role="status">Connecting…</p>
        <div class="call-video-stage" data-call-video-stage hidden><video data-call-remote-video autoplay playsinline></video><video class="call-local-video" data-call-local-video autoplay playsinline muted></video></div>
        <p class="call-quality" data-call-quality role="status"></p>
        <div class="call-controls"><button type="button" class="call-accept" data-call-accept>Answer</button><button type="button" class="call-mute" data-call-mute hidden aria-pressed="false">Mute</button><button type="button" class="call-camera" data-call-camera hidden aria-pressed="true">Camera off</button><button type="button" data-call-fullscreen hidden>Full screen</button><button type="button" class="call-switch-camera" data-call-switch hidden>Switch camera</button><button type="button" class="call-end" data-call-end>End call</button></div>
        <label class="call-speaker" data-call-speaker-wrap hidden>Audio output<select data-call-speaker aria-label="Speaker output"></select></label>
        <button type="button" class="call-play" data-call-play hidden>Tap to hear audio</button><audio data-call-audio autoplay playsinline></audio>
        <p class="call-help" data-call-network-warning hidden>Internet calls need the company TURN server. Direct calls on the same network may still connect.</p>
        <p class="call-help">Minimize to use the app during a call. Refreshing or closing this tab ends the call.</p>
    </dialog>
</div>
@endif
@endauth
