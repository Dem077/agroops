@auth
<nav class="app-nav" aria-label="Application navigation">
    <a href="{{ auth()->user()->approved_at && auth()->user()->active ? route('board') : route('profile.edit') }}" class="app-nav-brand" data-leave-board aria-label="AgroNAT home"><img src="/agro-logo.svg" alt="Agro National"></a>
    <time class="nav-clock" data-live-clock datetime="{{ now()->toIso8601String() }}" data-timezone="{{ config('app.timezone') }}" aria-label="Current date and time in Maldives"><span data-live-date>{{ now()->format('D, d M Y') }}</span><span data-live-time>{{ now()->format('h:i:s A') }}</span></time>
    <div class="app-nav-links" id="app-navigation" aria-label="Main menu">

    @if(auth()->user()->approved_at && auth()->user()->active)
        <a class="nav-wide" data-leave-board href="{{ route('board') }}">Overview</a>
        <a class="nav-wide" data-leave-board href="{{ route('staff.index') }}">Staff</a>
        <a class="nav-messages-link" data-leave-board href="{{ route('conversations.index') }}">Messages</a><a class="nav-wide" data-leave-board href="{{ route('calls.history') }}">Calls</a>
        <a data-leave-board href="{{ route('notifications.index') }}" class="notification-link" aria-label="Notifications"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span class="nav-notification-label">Notifications</span><span class="notification-count" data-unread-count @if(auth()->user()->unreadNotifications()->count()===0) hidden @endif>{{ auth()->user()->unreadNotifications()->count() }}</span></a>
        @if(auth()->user()->role==='admin')<a class="nav-wide" data-leave-board href="{{ route('admin.dashboard') }}">Admin dashboard</a><a class="nav-access-link" data-leave-board href="{{ route('admin.users') }}">Access</a>@endif
    @endif
    </div>
    <details class="account-menu"><summary aria-label="Account for {{ auth()->user()->name }}"><span class="account-initial" aria-hidden="true">{{ mb_substr(auth()->user()->name,0,1) }}</span><span class="account-label">{{ explode(' ',auth()->user()->name)[0] }}</span></summary><div class="account-dropdown"><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }}</small><x-theme-toggle />@if(auth()->user()->approved_at && auth()->user()->active)<button type="button" class="pwa-menu-action" data-enable-notifications>Enable notifications</button><small data-notification-setting-status role="status"></small>@endif<button type="button" class="pwa-menu-action" data-pwa-open data-pwa-entry hidden>Install AgroNAT</button><a data-leave-board href="{{ route('profile.edit') }}">My profile</a>@if(auth()->user()->role==='admin')<a class="nav-wide" data-leave-board href="{{ route('admin.dashboard') }}">Admin dashboard</a><a data-leave-board href="{{ route('admin.dashboard') }}">Admin dashboard</a><a data-leave-board href="{{ route('admin.users') }}">Manage access</a>@endif<form method="post" action="{{ route('logout') }}" data-navigate>@csrf<button type="submit">Sign out</button></form></div></details>
</nav>
@endauth
