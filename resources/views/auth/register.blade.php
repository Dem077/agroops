@extends('layout')
@section('title','Create profile · AgroNAT')
@section('content')
<main class="login-shell"><section class="login-card"><div class="auth-brand-row"><div class="brand"><img class="brand-logo" src="/agro-logo.svg" alt="Agro National"></div><x-theme-toggle /></div><h1>Create your profile</h1><p class="login-copy">Admin will approve your department and access before you can enter the workspace.</p>
@if($errors->any())<div class="form-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('register') }}">@csrf
<label>Full name<input name="name" value="{{ old('name') }}" required maxlength="200" autocomplete="name"></label>
<label>Username<input name="username" value="{{ old('username') }}" required minlength="3" maxlength="50" autocomplete="username" autocapitalize="none"></label>
<label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
<label>Password<span class="password-field"><input id="new-password" name="password" type="password" required minlength="8" autocomplete="new-password"><x-password-toggle target="new-password" /></span></label>
<label>Confirm password<span class="password-field"><input id="confirm-password" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password"><x-password-toggle target="confirm-password" /></span></label>
<button class="primary-button">Create profile</button></form><p class="registration-link">Already registered? <a href="{{ route('login') }}">Sign in</a></p></section></main>
@endsection
