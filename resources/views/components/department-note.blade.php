@props(['department', 'note', 'date', 'conversation' => null])
@php $title = \App\Support\BoardSchema::DEPARTMENTS[$department]; $field = $department === 'production' ? 'production_note' : 'department_note'; @endphp
<section class="schedule-remarks shared-production-note">
    <header><div><h3>{{ $title }} note</h3><p>Shared group: Sales, Marketing, Operations &amp; Production, with HODs and Admin.</p></div><x-chat-icon name="group"/></header>
    @if($note !== '')<p class="production-note-text">{{ $note }}</p>@endif
    @if($conversation)<a class="shared-group-link" data-leave-board href="{{ route('conversations.show', $conversation) }}">Open departments group chat →</a>@endif
    @can('edit-department', $department)
    <form method="post" action="{{ $department === 'production' ? route('production.notes') : route('department.notes', $department) }}" data-navigate>
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="client_token" value="{{ old('client_token', (string) \Illuminate\Support\Str::uuid()) }}">
        <label>New {{ strtolower($title) }} note<textarea name="{{ $field }}" rows="3" maxlength="4000" required placeholder="Share a department update with the group…">{{ old($field) }}</textarea></label>
        <div class="schedule-remarks-actions"><small>Posted as a group message. Members can reply in Messages.</small><button type="submit" class="primary-button">Share to group chat</button></div>
    </form>
    @else
        @if($note === '')<p>No {{ strtolower($title) }} note shared yet.</p>@endif
    @endcan
</section>
