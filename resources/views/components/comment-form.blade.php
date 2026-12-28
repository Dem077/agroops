@props(['department','date'])
@can('comment-department')
<form method="post" action="{{ route('comments.store',$department) }}" class="comment-form" data-navigate>@csrf<input type="hidden" name="board_date" value="{{ $date }}"><input type="hidden" name="client_token" value="{{ \Illuminate\Support\Str::uuid() }}"><label>Add comment<textarea name="body" rows="3" maxlength="4000" required placeholder="Share an update, question or action for this department…">{{ old('body') }}</textarea></label><small>The department HOD and Admin will receive an in-app notification.</small><button class="logout-button">Post comment</button></form>
@endcan
