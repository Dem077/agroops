@props(['note', 'date', 'conversation' => null])
<section class="schedule-remarks shared-production-note">
    <header><div><h3>Productions note</h3><p>Shared group: Sales, Marketing, Operations &amp; Productions, with HODs and Admin.</p></div><x-chat-icon name="group"/></header>
    @if($note !== '')<p class="production-note-text">{{ $note }}</p>@endif
    @if($conversation)<a class="shared-group-link" data-leave-board href="{{ route('conversations.show', $conversation) }}">Open departments group chat →</a>@endif
    @can('edit-department', 'production')
    <form method="post" action="{{ route('production.notes') }}" data-navigate>
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="client_token" value="{{ old('client_token', (string) \Illuminate\Support\Str::uuid()) }}">
        <label>New production note<textarea name="production_note" rows="3" maxlength="4000" required placeholder="Share a harvest update with the departments group…">{{ old('production_note') }}</textarea></label>
        <div class="schedule-remarks-actions"><small>Posted as a group message. Members can reply in Messages.</small><button type="submit" class="primary-button">Share to group chat</button></div>
    </form>
    @else
        @if($note === '')<p>No production note shared yet.</p>@endif
    @endcan
</section>
