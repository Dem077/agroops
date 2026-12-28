@auth
<nav class="app-nav" aria-label="Application navigation">
    <a href="{{ auth()->user()->approved_at && auth()->user()->active ? route('board') : route('profile.edit') }}" class="app-nav-brand" data-leave-board aria-label="AgroNAT home"><img src="/agro-logo.svg" alt="Agro National"></a>
    <button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="app-navigation" data-menu-toggle><svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <button class="nav-backdrop" type="button" aria-label="Close navigation" tabindex="-1" data-menu-backdrop></button>
    <div class="app-nav-links" id="app-navigation" aria-label="Main menu">
    <div class="drawer-header"><img src="/agro-logo.svg" alt="Agro National"><button type="button" aria-label="Close navigation" data-menu-close>×</button></div>
    @if(auth()->user()->approved_at && auth()->user()->active)
        @if(request()->routeIs('board'))<form method="get" action="{{ route('board') }}" id="date-form" class="nav-date"><label>Date<input type="date" name="date" value="{{ request('date',today()->format('Y-m-d')) }}" required data-board-date></label><noscript><button type="submit">View date</button></noscript></form>@endif
        <a class="nav-wide" data-leave-board href="{{ route('board') }}">Overview</a>
        <a class="nav-wide" data-leave-board href="{{ route('staff.index') }}">Staff</a>
        <a data-leave-board href="{{ route('conversations.index') }}">Messages</a>
        <a data-leave-board href="{{ route('notifications.index') }}" class="notification-link" aria-label="Notifications"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span class="nav-notification-label">Notifications</span><span class="notification-count" data-unread-count @if(auth()->user()->unreadNotifications()->count()===0) hidden @endif>{{ auth()->user()->unreadNotifications()->count() }}</span></a>
        @if(auth()->user()->role==='admin')<a data-leave-board href="{{ route('admin.users') }}">Access</a>@endif
    @endif
    </div>
    <details class="account-menu"><summary><span class="account-initial" aria-hidden="true">{{ mb_substr(auth()->user()->name,0,1) }}</span><span class="account-label">{{ explode(' ',auth()->user()->name)[0] }}</span></summary><div class="account-dropdown"><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }}</small><a data-leave-board href="{{ route('profile.edit') }}">My profile</a><form method="post" action="{{ route('logout') }}" data-navigate>@csrf<button type="submit">Sign out</button></form></div></details>
</nav>
@endauth
