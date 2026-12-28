@auth
<nav class="app-nav" aria-label="Application navigation">
    <a href="{{ auth()->user()->approved_at && auth()->user()->active ? route('board') : route('profile.edit') }}" class="app-nav-brand" data-leave-board>AgroNAT</a>
    <div>
    @if(auth()->user()->approved_at && auth()->user()->active)
        <a class="nav-wide" data-leave-board href="{{ route('board') }}">Board</a>
        <a class="nav-wide" data-leave-board href="{{ route('staff.index') }}">Staff</a>
        <a data-leave-board href="{{ route('conversations.index') }}">Messages</a>
        <a data-leave-board href="{{ route('notifications.index') }}" class="notification-link" aria-label="Notifications"><span aria-hidden="true">♧</span><span class="nav-notification-label">Notifications</span><span class="notification-count" data-unread-count @if(auth()->user()->unreadNotifications()->count()===0) hidden @endif>{{ auth()->user()->unreadNotifications()->count() }}</span></a>
        @if(auth()->user()->role==='admin')<a data-leave-board href="{{ route('admin.users') }}">Access</a>@endif
    @endif
    <a data-leave-board href="{{ route('profile.edit') }}">Profile</a>
    </div>
</nav>
@endauth
