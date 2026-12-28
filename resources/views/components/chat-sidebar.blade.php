@props(['conversations','people','selected'=>null])
<aside class="chat-sidebar" data-inbox-updates="{{ route('conversations.inbox',['page'=>$conversations->currentPage()]) }}" data-selected-conversation="{{ $selected?->id }}">
    <header class="inbox-header"><div><h1>Chats</h1><span data-chat-connection>Connecting…</span></div><button type="button" class="chat-icon-button" data-new-chat title="New chat" aria-label="New chat"><x-chat-icon name="plus"/></button></header>
    <label class="chat-search"><x-chat-icon name="search"/><input type="search" placeholder="Search chats" aria-label="Search chats" data-chat-search></label>
    <div class="chat-list" data-chat-list>
    @forelse($conversations as $item)
        @php $peer=$item->participants->firstWhere('id','!=',auth()->id()); $label=$item->labelFor(auth()->user()); @endphp
        <a class="chat-list-item {{ $selected?->id === $item->id ? 'selected' : '' }}" href="{{ route('conversations.show',$item) }}" @if($selected?->id === $item->id) aria-current="page" @endif data-chat-label="{{ mb_strtolower($label) }}">
            <span class="chat-avatar">@if($item->type==='group')<x-chat-icon name="group"/>@elseif($peer?->avatar_path)<img src="{{ route('profile.avatar',$peer) }}" alt="">@else{{ mb_substr($label,0,1) }}@endif @if($item->type==='direct' && $peer)<i data-online-dot="{{ $peer->id }}" hidden></i>@endif</span>
            <span class="chat-list-copy"><span class="chat-list-top"><strong>{{ $label }}</strong><time>{{ $item->latestMessage?->created_at->format('H:i') }}</time></span><span class="chat-list-bottom"><span>{{ $item->latestMessage ? ($item->latestMessage->body ?: 'Attachment') : ($item->type==='group' ? $item->participants->count().' members' : 'Say hello') }}</span>@if($item->unread_count)<b class="chat-unread">{{ $item->unread_count }}</b>@endif</span></span>
        </a>
    @empty<div class="chat-list-empty"><x-chat-icon name="chat"/><strong>Your chats start here</strong><p>Message a colleague or create a group.</p><button type="button" data-new-chat>Start a chat</button></div>@endforelse
    </div>
    @if($conversations->hasPages())<nav class="chat-list-pagination" aria-label="Chat pages">@if($conversations->previousPageUrl())<a href="{{ $conversations->previousPageUrl() }}">← Previous</a>@endif @if($conversations->nextPageUrl())<a href="{{ $conversations->nextPageUrl() }}">More chats →</a>@endif</nav>@endif
</aside>
<dialog class="new-chat-dialog" data-new-chat-dialog @if($errors->any()) data-show-errors @endif>
    <header><h2>New conversation</h2><button class="chat-icon-button" type="button" data-close-chat aria-label="Close"><x-chat-icon name="close"/></button></header>
    @if($errors->any())<div class="error-banner" role="alert">{{ $errors->first() }}</div>@endif
    <section class="new-conversation"><form method="post" action="{{ route('conversations.store') }}">@csrf
        <label>Chat type<select name="type"><option value="direct" @selected(old('type')==='direct')>Direct message</option><option value="group" @selected(old('type')==='group')>Group chat</option></select></label>
        <label data-group-name @if(old('type')!=='group') hidden @endif>Group name<input name="name" value="{{ old('name') }}" maxlength="100" placeholder="e.g. Dispatch team" @required(old('type')==='group')></label>
        <label>Find staff<input type="search" data-people-search placeholder="Name, staff ID or department"></label>
        <fieldset class="people-picker"><legend data-picker-label>Choose colleagues</legend>@foreach($people as $person)<label data-person-search="{{ mb_strtolower($person->name.' '.$person->staff_number.' '.(\App\Support\BoardSchema::departments()[$person->department] ?? 'Admin')) }}"><input type="checkbox" name="participants[]" value="{{ $person->id }}" @checked(in_array($person->id,old('participants',[])))><span class="chat-avatar mini">{{ mb_substr($person->name,0,1) }}<i data-online-dot="{{ $person->id }}" hidden></i></span><span>{{ $person->name }}<small>{{ $person->staff_number ? $person->staff_number.' · ' : '' }}{{ \App\Support\BoardSchema::departments()[$person->department] ?? 'Admin' }}</small></span></label>@endforeach</fieldset>
        <p class="picker-hint" data-picker-hint>Select one colleague for a direct message.</p><button class="primary-button" type="submit">Start conversation</button>
    </form></section>
</dialog>
