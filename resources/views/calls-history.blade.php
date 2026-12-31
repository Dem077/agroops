@extends('layout')
@section('title', 'Calls · AgroNAT')
@section('content')
<main class="workspace-shell call-history"><header class="workspace-heading"><div><h1>Recent calls</h1><p>Voice and video calls · only your call history is visible here.</p></div><a class="logout-button" href="{{ route('staff.index') }}" data-leave-board>Call a colleague</a></header>
@forelse($calls as $call)
    @php $incoming=$call->callee_id===auth()->id(); $person=$incoming ? $call->caller : $call->callee; @endphp
    <article class="call-history-card {{ $call->status==='missed' ? 'missed' : '' }}">
        <span class="chat-avatar">@if($person->avatar_path)<img src="{{ route('profile.avatar', $person) }}" alt="">@else{{ mb_substr($person->name,0,1) }}@endif</span>
        <div><h2>{{ $person->name }}</h2><p>{{ $incoming ? 'Incoming' : 'Outgoing' }} {{ $call->call_type }} · {{ ucfirst($call->status) }} @if($call->duration_seconds) · {{ intdiv($call->duration_seconds,60) }}:{{ str_pad((string)($call->duration_seconds%60),2,'0',STR_PAD_LEFT) }}@endif</p><time datetime="{{ $call->created_at->toIso8601String() }}">{{ $call->created_at->format('d M Y · H:i') }}</time></div>
        @if($person->active && $person->approved_at)<div class="call-history-actions"><button type="button" class="chat-icon-button" data-call-user="{{ $person->id }}" data-call-type="voice" aria-label="Voice call {{ $person->name }}"><x-chat-icon name="phone"/></button><button type="button" class="chat-icon-button" data-call-user="{{ $person->id }}" data-call-type="video" aria-label="Video call {{ $person->name }}"><x-chat-icon name="video"/></button></div>@endif
    </article>
@empty<p class="directory-empty">No calls yet. Call a colleague from Contacts or a chat.</p>@endforelse
{{ $calls->links() }}
</main>
@endsection
