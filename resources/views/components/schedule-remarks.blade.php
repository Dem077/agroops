@props(['department', 'date', 'recipients'])
@can('manage-staff', $department)
<section class="schedule-remarks">
    <header><div><h3>HOD / Admin remarks</h3><p>Send a private message about the daily schedule.</p></div><x-chat-icon name="chat"/></header>
    <form method="post" action="{{ route('schedule.remarks', $department) }}" data-navigate>
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="client_token" value="{{ old('client_token', (string) \Illuminate\Support\Str::uuid()) }}">
        <label>Send to<select name="recipient_id" @disabled($recipients->isEmpty())><option value="">All {{ \App\Support\BoardSchema::DEPARTMENTS[$department] }} staff accounts ({{ $recipients->count() }})</option>@foreach($recipients as $recipient)<option value="{{ $recipient->id }}" @selected((string)old('recipient_id') === (string)$recipient->id)>{{ $recipient->name }}{{ $recipient->staff_number ? ' · '.$recipient->staff_number : '' }}</option>@endforeach</select></label>
        <label>Remark<textarea name="body" maxlength="4000" rows="3" required placeholder="Write an instruction or feedback for the staff…" @disabled($recipients->isEmpty())>{{ old('body') }}</textarea></label>
        <div class="schedule-remarks-actions"><small>{{ $recipients->isEmpty() ? 'No active staff accounts are linked to this schedule.' : 'Delivered to Messages with an in-app notification.' }}</small><button type="submit" class="primary-button" @disabled($recipients->isEmpty())>Send remark</button></div>
    </form>
</section>
@endcan
