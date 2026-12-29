@extends('layout')
@section('content')
<main class="login-shell">
    <section class="login-card">
        <div class="auth-brand-row"><div class="brand"><img src="/agro-logo.svg" class="brand-logo" alt="Agro National"></div><x-theme-toggle /></div>
        <p class="eyebrow">DAILY OPERATIONS</p>
        <h1>Welcome back</h1>
        <p class="login-copy">Sign in to view the full board and update your department.</p>
        <form method="post" action="{{ route('login') }}">
            @csrf
            <label>Staff number, username or full name<input name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus placeholder="e.g. 0002"></label>
            <label>Password<span class="password-field"><input id="login-password" name="password" type="password" autocomplete="current-password" required><x-password-toggle target="login-password" /></span></label>
            @error('username')<p class="form-error" role="alert">{{ $message }}</p>@enderror
            @error('password')<p class="form-error" role="alert">{{ $message }}</p>@enderror
            <label class="remember-me"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
            <button class="primary-button" type="submit">Sign in</button>
        </form>
        <p class="registration-link">New staff member? <a href="{{ route('register') }}">Create your profile</a></p>
        <button type="button" class="pwa-login-install" data-pwa-open data-pwa-entry hidden>Install AgroNAT on this device</button>
        <p class="login-foot">Agro National · Company workspace</p>
    </section>
</main>
@endsection
