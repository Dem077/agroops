@props(['department', 'date', 'recipients'])
@can('manage-staff', $department)
<dialog class="staff-remark-dialog" data-staff-remark-dialog data-remark-department="{{ $department }}" @if($errors->has('body') || $errors->has('recipient_id')) data-show-remark-errors @endif aria-labelledby="staff-remark-title">
    <header><div><h3 id="staff-remark-title">Send private remark</h3><p data-staff-remark-name>{{ $recipients->firstWhere('id', (int)old('recipient_id'))?->name ?? 'Select a staff member from the schedule' }}</p></div><button type="button" class="remark-close" data-close-staff-remark aria-label="Close remark">×</button></header>
    <form method="post" action="{{ route('schedule.remarks', $department) }}" data-navigate>
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="client_token" value="{{ old('client_token', (string) \Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" name="recipient_id" value="{{ old('recipient_id') }}" required>
        <label>Remark<textarea name="body" maxlength="4000" rows="4" required placeholder="Write an instruction or feedback for this staff member…">{{ old('body') }}</textarea></label>
        <small>Delivered privately to this staff member’s Messages, with a notification.</small>
        <div class="staff-remark-actions"><button type="button" class="logout-button" data-close-staff-remark>Cancel</button><button type="submit" class="primary-button">Send remark</button></div>
    </form>
</dialog>
@endcan
