@extends('layout')
@section('title','Staff directory · AgroNAT')
@section('content')
@php
    $manageable = collect($departments)->filter(fn($title,$key) => auth()->user()->can('manage-staff',$key));
    $addDepartment = $manageable->has(old('_staff_department',request('department'))) ? old('_staff_department',request('department')) : $manageable->keys()->first();
@endphp
<main class="directory-shell staff-directory phonebook" data-phonebook>
    <header class="phonebook-header"><div><h1>Contacts</h1></div>@if($manageable->isNotEmpty())<button type="button" class="phonebook-add-button" data-toggle-add aria-expanded="{{ str_starts_with(old('_staff_form',''),'new-') ? 'true' : 'false' }}">+ Add staff</button>@endif</header>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert"><strong>Could not save the staff record.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($manageable->isNotEmpty())<details class="phonebook-add" data-add-panel @if(str_starts_with(old('_staff_form',''),'new-')) open @endif><summary>Add a staff member</summary><form method="post" action="{{ route('staff.store',$addDepartment) }}" class="staff-record-form" data-add-staff-form>@csrf<label>Department<select name="_staff_department" data-add-staff-department>@foreach($manageable as $key=>$title)<option value="{{ $key }}" data-action="{{ route('staff.store',$key) }}" @selected($addDepartment===$key)>{{ $title }}</option>@endforeach</select></label><x-staff-fields :scope="'new-'.$addDepartment"/><button class="primary-button">Add staff member</button></form></details>@endif
    <div class="phonebook-tools">
        <nav class="directory-scope-links" aria-label="Staff scope"><a href="{{ route('staff.index') }}" data-directory-scope="" @if(!request('department')) aria-current="page" @endif>All staff</a>@if(auth()->user()->department)<a href="{{ route('staff.index',['department'=>auth()->user()->department]) }}" data-directory-scope="{{ auth()->user()->department }}" @if(request('department')===auth()->user()->department) aria-current="page" @endif>My department</a>@endif</nav>
        <form method="get" action="{{ route('staff.index') }}" class="phonebook-search-form" data-directory-search><input type="hidden" name="letter" value="{{ request('letter') }}">
            <label class="phonebook-search"><x-chat-icon name="search"/><span class="sr-only">Search staff</span><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ auth()->user()->can('view-staff-contacts') ? 'Search name, staff ID or phone…' : 'Search name, staff ID or designation…' }}" maxlength="100" autocomplete="off" data-directory-query></label>
            <label class="phonebook-department"><span class="sr-only">Department</span><span class="phonebook-filter-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M4 7h16M7 12h10M10 17h4"/></svg></span><select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $key=>$title)<option value="{{ $key }}" @selected(request('department')===$key)>{{ $title }}</option>@endforeach</select></label>
            <button type="button" class="phonebook-clear" aria-label="Clear search" data-directory-clear>Clear</button><noscript><button class="primary-button" type="submit">Search</button></noscript>
        </form>
    </div>
    <p class="phonebook-search-error" role="alert" data-directory-error hidden></p>
    <a class="phonebook-my-card" href="{{ route('profile.edit') }}"><span class="phonebook-avatar">@if(auth()->user()->avatar_path)<img src="{{ route('profile.avatar',auth()->user()) }}" alt="">@else{{ mb_substr(auth()->user()->name,0,1) }}@endif</span><span><strong>{{ auth()->user()->name }}</strong><small>My card</small></span><span class="my-card-arrow" aria-hidden="true">›</span></a>
    <div class="phonebook-with-index"><div class="phonebook-results" data-directory-results aria-busy="false">@include('staff.results')</div><nav class="phonebook-index" aria-label="Browse contacts by initial">@foreach([...range('A','Z'),'#'] as $letter)<a href="{{ route('staff.index',array_filter(['department'=>request('department'),'letter'=>$letter])) }}" data-directory-letter="{{ $letter }}" @if(request('letter')===$letter) aria-current="page" @endif aria-label="{{ $letter === '#' ? 'Other initials' : 'Names starting with '.$letter }}">{{ $letter }}</a>@endforeach</nav></div>
</main>
<nav class="mobile-nav directory-mobile-nav" aria-label="App navigation"><a href="{{ route('board') }}"><span aria-hidden="true">▦</span>Overview</a><a href="{{ route('staff.index') }}" aria-current="page"><span aria-hidden="true">♙</span>Contacts</a></nav>
@endsection
