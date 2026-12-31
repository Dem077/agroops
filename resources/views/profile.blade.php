@extends('layout')
@section('title','My profile · AgroNAT')
@section('content')
<main class="workspace-shell profile-shell"><h1>My profile</h1>
@if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
@if(!$user->approved_at || !$user->active)<div class="pending-banner">{{ !$user->active ? 'Your workspace access is inactive. Contact Admin.' : 'Waiting for Admin to assign your department and approve access.' }}</div>@else<p class="profile-access">{{ ucfirst($user->role) }}{{ $user->department ? ' · '.\App\Support\BoardSchema::departments()[$user->department] : '' }} · Access assigned by Admin</p>@endif
@if($errors->any())<div class="error-banner" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if($user->avatar_path)<img class="profile-avatar" src="{{ route('profile.avatar',$user) }}" alt="Your profile photo">@endif
@if($user->staff_number)<p class="profile-access">Staff number / username: <strong>{{ $user->staff_number }}</strong></p>@endif
<form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="profile-form">@csrf @method('PUT')
<label>Full name<input name="name" value="{{ old('name',$user->name) }}" required maxlength="200" autocomplete="name"></label><label>Email<input name="email" type="email" value="{{ old('email',$user->email) }}" required autocomplete="email"></label><label>Designation<input name="designation" value="{{ old('designation',$user->designation) }}" maxlength="120"></label><label>Phone<input name="phone" type="tel" inputmode="tel" value="{{ old('phone',$user->phone) }}" maxlength="50" autocomplete="tel"></label><label>Profile photo<input name="avatar" type="file" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG or WebP, up to 2 MB.</small></label><p>Only Admin can change your department or account role.</p><button class="primary-button">Save profile</button></form>
@if($user->must_change_password)<div class="error-banner" role="alert">Change your initial password before using AgroNAT. Choose a new password that only you know.</div>@endif
<section class="profile-password" id="change-password"><h2>Change my password</h2><form method="post" action="{{ route('profile.password') }}" class="profile-form">@csrf @method('PUT')<label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label><label>New password<input name="password" type="password" autocomplete="new-password" minlength="8" required></label><label>Confirm new password<input name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required></label><button class="primary-button">Change password</button></form></section>
<form method="post" action="{{ route('logout') }}" class="profile-logout">@csrf<button class="logout-button">Sign out</button></form>
</main>
@endsection
