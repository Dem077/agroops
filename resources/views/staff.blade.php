@extends('layout')
@section('title','Staff directory · AgroNAT')
@section('content')
<main class="directory-shell staff-directory">
    <header class="directory-header"><div class="identity"><a href="{{ route('board') }}"><img class="brand-logo" src="/agro-logo.svg" alt="Agro National"></a><div><p class="eyebrow">AGRONAT · PEOPLE</p><h1>Staff directory</h1><p>Set up and manage department staff. Admin and HODs can view all staff details.</p></div></div><a class="logout-button" href="{{ route('board') }}">← Daily board</a></header>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert"><strong>Could not save the staff record.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <nav class="directory-scope-links" aria-label="Staff scope"><a href="{{ route('staff.index') }}" @if(!request('department')) aria-current="page" @endif>All staff</a>@if(auth()->user()->department)<a href="{{ route('staff.index',['department'=>auth()->user()->department]) }}" @if(request('department')===auth()->user()->department) aria-current="page" @endif>My department</a>@endif</nav><form method="get" class="staff-filters"><label>Search staff<input name="q" value="{{ request('q') }}" placeholder="{{ auth()->user()->can('view-staff-contacts') ? 'Name, staff ID, letters or phone number' : 'Name, staff ID, letters or designation' }}" maxlength="100"></label><label>Department<select name="department"><option value="">All departments</option>@foreach($departments as $key=>$title)<option value="{{ $key }}" @selected(request('department')===$key)>{{ $title }}</option>@endforeach</select></label><button class="primary-button">Search</button><a href="{{ route('staff.index') }}">Clear</a></form>
    <p class="directory-results" role="status">{{ $page->total() }} {{ $page->total() === 1 ? 'staff member' : 'staff members' }}{{ request('q') ? ($page->total() === 1 ? ' matches your search' : ' match your search') : ' in this directory' }}</p>
    @if($page->total() === 0)<div class="directory-empty-state"><h2>No staff found</h2><p>Try another name, staff ID, or department.</p><a href="{{ route('staff.index') }}">View all staff</a></div>@endif
    <div class="directory-departments">
    @foreach($departments as $department=>$title)
        @if((!request('department') || request('department')===$department) && ($members->where('department',$department)->isNotEmpty() || (!request('q') && request('department')===$department && auth()->user()->can('manage-staff',$department)) || (!request('q') && auth()->user()->department===$department && auth()->user()->can('manage-staff',$department))))
        @php
            $records=$members->where('department',$department);
            $editable=auth()->user()->can('manage-staff',$department);
        @endphp
        <section class="staff-department" id="staff-{{ $department }}"><div class="directory-section-heading"><div><h2>{{ $title }}</h2><p>{{ $records->where('active',true)->count() }} active · {{ $records->where('active',false)->count() }} inactive</p></div><span class="access-badge">{{ $editable ? 'Can manage' : 'View only' }}</span></div>
            @if($editable)<details class="staff-add" @if(old('_staff_form') === 'new-'.$department) open @endif><summary>+ Add {{ $title }} staff member</summary><form method="post" action="{{ route('staff.store',$department) }}" class="staff-record-form">@csrf<x-staff-fields :scope="'new-'.$department" /><button class="primary-button">Add staff member</button></form></details>@endif
            @if($records->isEmpty())<p class="directory-empty">No staff records on this page{{ request('q') ? ' match this search' : '' }}.</p>@endif
            <div class="staff-cards">
            @foreach($records as $member)
                <article class="staff-card {{ $member->active ? '' : 'staff-inactive' }}"><div class="staff-card-heading"><div class="staff-avatar" aria-hidden="true">{{ mb_substr($member->name,0,1) }}</div><div><h3>{{ $member->name }}</h3><small class="staff-number">{{ $member->staff_number ? 'Staff '.$member->staff_number : '' }}</small><p>{{ $member->designation ?: 'Designation not entered' }}</p></div><span class="staff-status">{{ $member->active ? 'Active' : 'Inactive' }}</span></div>
                    @can('view-staff-contacts')<dl class="staff-contact"><div><dt>Work location</dt><dd>{{ $member->work_location ?: 'Not entered' }}</dd></div><div><dt>Phone</dt><dd>@if($member->phone)@foreach(preg_split('/[\/,;]/',$member->phone) as $phone)<a href="tel:{{ preg_replace('/[^+0-9]/','',$phone) }}">{{ trim($phone) }}</a>@endforeach@else<span>Not entered</span>@endif</dd></div><div><dt>Email</dt><dd>@if($member->email)<a href="mailto:{{ $member->email }}">{{ $member->email }}</a>@else<span>Not entered</span>@endif</dd></div></dl>@endcan
                    @if($editable)<details class="staff-edit" @if(old('_staff_form') === 'member-'.$member->id) open @endif><summary>Edit record</summary><form method="post" action="{{ route('staff.member.update',$member) }}" class="staff-record-form">@csrf @method('PUT')<x-staff-fields :member="$member" :scope="'member-'.$member->id" /><p>Mark inactive to remove from future attendance. This record and historical entries remain available.</p><button class="primary-button">Save record</button></form></details>@endif
                </article>
            @endforeach
            </div>
        </section>
        @endif
    @endforeach
    </div>
    <div class="pagination">{{ $page->links() }}</div>
</main>
<nav class="mobile-nav directory-mobile-nav" aria-label="App navigation"><a href="{{ route('board') }}"><span aria-hidden="true">▦</span>Daily board</a><a href="{{ route('staff.index') }}" aria-current="page"><span aria-hidden="true">♙</span>Staff directory</a></nav>
@endsection
