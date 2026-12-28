@extends('layout')
@section('title','Staff directory · AgroNAT')
@section('content')
@php
    $manageable = collect($departments)->filter(fn($title,$key) => auth()->user()->can('manage-staff',$key));
    $addDepartment = $manageable->has(old('_staff_department',request('department'))) ? old('_staff_department',request('department')) : $manageable->keys()->first();
@endphp
<main class="directory-shell staff-directory phonebook phonebook-simplified" data-phonebook>
    <header class="phonebook-header"><div><h1>Contacts</h1></div>@if($manageable->isNotEmpty())<button type="button" class="phonebook-add-button" data-toggle-add aria-expanded="{{ str_starts_with(old('_staff_form',''),'new-') ? 'true' : 'false' }}">+ Add staff</button>@endif</header>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert"><strong>Could not save the staff record.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($manageable->isNotEmpty())<details class="phonebook-add" data-add-panel @if(str_starts_with(old('_staff_form',''),'new-')) open @endif><summary>Add a staff member</summary><form method="post" action="{{ route('staff.store',$addDepartment) }}" class="staff-record-form" data-add-staff-form>@csrf<label>Department<select name="_staff_department" data-add-staff-department>@foreach($manageable as $key=>$title)<option value="{{ $key }}" data-action="{{ route('staff.store',$key) }}" @selected($addDepartment===$key)>{{ $title }}</option>@endforeach</select></label><x-staff-fields :scope="'new-'.$addDepartment"/><button class="primary-button">Add staff member</button></form></details>@endif
    <div class="phonebook-tools">
        <form method="get" action="{{ route('staff.index') }}" class="phonebook-search-form" data-directory-search><input type="hidden" name="letter" value="{{ request('letter') }}">
            <label class="phonebook-department"><span class="phonebook-filter-label">Department</span><select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $key=>$title)<option value="{{ $key }}" @selected(request('department')===$key)>{{ $title }}</option>@endforeach</select></label>
            <div class="phonebook-search"><x-chat-icon name="search"/><span class="sr-only">Search staff</span><input type="search" aria-label="Search staff" name="q" value="{{ request('q') }}" placeholder="{{ auth()->user()->can('view-staff-contacts') ? 'Search name, staff ID or phone…' : 'Search name, staff ID or designation…' }}" maxlength="100" autocomplete="off" data-directory-query><button type="button" class="phonebook-clear" aria-label="Clear search" title="Clear search" data-directory-clear>×</button></div>

            <noscript><button class="primary-button" type="submit">Search</button></noscript>
        </form>
    </div>
    <p class="phonebook-search-error" role="alert" data-directory-error hidden></p>
    <div class="phonebook-results" data-directory-results aria-busy="false">@include('staff.results')</div>
</main>
@endsection
