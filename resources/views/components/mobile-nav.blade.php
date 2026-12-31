@auth
@if(auth()->user()->approved_at && auth()->user()->active && auth()->user()->role!=='pending')
<nav class="mobile-nav app-bottom-nav" aria-label="App navigation">
    <a href="{{ route('board') }}" data-leave-board @if(request()->routeIs('board', 'production')) aria-current="page" @endif><x-chat-icon name="overview"/><span>Overview</span></a>
    <a href="{{ route('staff.index') }}" data-leave-board @if(request()->routeIs('staff.*')) aria-current="page" @endif><x-chat-icon name="group"/><span>Contacts</span></a>
    <a href="{{ route('conversations.index') }}" data-leave-board @if(request()->routeIs('conversations.*')) aria-current="page" @endif><x-chat-icon name="chat"/><span>Chats</span></a>
    <a href="{{ route('notifications.index') }}" data-leave-board @if(request()->routeIs('notifications.*')) aria-current="page" @endif><x-chat-icon name="bell"/><span>Alerts</span><b class="mobile-alert-badge" data-unread-count @if(auth()->user()->unreadNotifications()->count()===0) hidden @endif>{{ auth()->user()->unreadNotifications()->count() }}</b></a>
</nav>
@endif
@endauth
