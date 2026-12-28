@extends('layout')
@section('content')
<div id="board-stage">
<main class="app-shell board-workspace" id="board-shell">
    <header class="page-header board-toolbar">
        <div class="board-intro"><h1 class="board-title">Department overview</h1><p>Attendance, tasks and department updates for the selected date.</p></div>
        <div class="header-right">
            <div class="board-meta">
                <form method="get" id="date-form"><label>Date<input type="date" name="date" value="{{ $date }}" required data-board-date></label><input type="hidden" name="tv" value="{{ request('tv') ? 1 : 0 }}"><button class="sr-only" type="submit">Open date</button></form>
                <form method="post" action="{{ route('board.metadata', $date) }}" data-autosave class="metadata-form">
                    @csrf @method('PUT')<input type="hidden" name="version" value="{{ $metadata?->version ?? 0 }}">
                    <label>Site<input name="site" value="{{ $metadata?->site }}" @readonly(!auth()->user()->can('edit-metadata')) placeholder="Site"></label>
                    <label>Duty lead<input name="duty_lead" value="{{ $metadata?->duty_lead }}" @readonly(!auth()->user()->can('edit-metadata')) placeholder="Name"></label>
                    @can('edit-metadata')<noscript><button type="submit">Save details</button></noscript>@endcan
                </form>
                <div class="updated-meta"><span>Updated at</span><strong data-updated>{{ collect($sections)->pluck('record.updated_at')->filter()->max()?->format('H:i') ?? '—' }}</strong></div>
            </div>
            <div class="user-actions"><span class="save-state" aria-live="polite" data-global-status><i></i>All changes saved</span><button type="button" class="logout-button" data-tv-toggle aria-pressed="false">TV view</button><button type="button" class="logout-button" data-install hidden>Install app</button></div>
        </div>
    </header>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert">{{ $errors->first() }}</div>@endif
    <div class="error-banner" data-save-error role="alert" hidden></div>
    <nav class="quick-nav" aria-label="Board sections">@foreach(\App\Support\BoardSchema::DEPARTMENTS as $key=>$title)<a href="#{{ $key }}">{{ $title }}</a>@endforeach<a href="#handover">Handover</a></nav>
    <div class="department-grid">
    @foreach($sections as $department=>$section)
        @php
            $data = $section['data']; $editable = auth()->user()->can('edit-department', $department); $title = $section['title'];
            $counts = array_fill_keys(['P','L','S','O','A'],0); $total = 0;
            foreach($data['roster']['rows'] as $row) { if(trim($row[0] ?? '') !== '') { $total++; if(array_key_exists($row[1] ?? '',$counts)) $counts[$row[1]]++; } }
        @endphp
        <section class="department {{ $department === 'production' ? 'warehouse' : $department }}" id="{{ $department }}" data-department="{{ $department }}">
            <div class="department-heading"><span class="department-number">0{{ $loop->iteration }}</span><h2>{{ $title }}</h2><span class="department-strapline">{{ $editable ? 'Your editable section' : 'View only' }}</span></div>
            <div class="attendance-summary"><div class="attendance-card total"><b>Total roster</b><strong data-count="total">{{ $total }}</strong></div>@foreach(['P'=>'Present','L'=>'Leave','S'=>'Sick','O'=>'Off','A'=>'Absent'] as $letter=>$meaning)<div class="attendance-card"><b>{{ $meaning }} ({{ $letter }})</b><strong data-count="{{ $letter }}">{{ $counts[$letter] }}</strong></div>@endforeach</div>
            <div class="staff-management-slot">
            <a class="staff-directory-link" data-leave-board href="{{ route('staff.index',['department'=>$department]) }}">{{ $editable ? 'Manage' : 'View' }} {{ $title }} staff &amp; contacts <span>{{ count($section['staff']) }} active</span></a>
            </div>
            <form id="form-{{ $department }}" method="post" action="{{ route('board.update',[$date,$department]) }}" data-autosave data-department-form="{{ $department }}" class="department-form" data-editable="{{ $editable ? 'true' : 'false' }}">
                @csrf @method('PUT')<input type="hidden" name="version" value="{{ $section['record']?->version ?? 0 }}">
                <div class="module-heading"><h3>Staff / hourly assignments</h3><span>Task + location / job ref.</span></div>
                <x-board-table :headers="\App\Support\BoardSchema::rosterHeaders()" :rows="$data['roster']['rows']" prefix="data[roster][rows]" :label="$title.' staff / hourly assignments'" table-key="roster" :editable="$editable" :staff="$section['staff']" />
                <div class="module-list">
                @if($department === 'sales')<section class="module"><div class="module-heading"><h3>Today's sales summary</h3></div><div class="metrics-grid">@foreach(['Sales value · MVR','Quantity sold · kg','Buying customers','Orders','Customers contacted','Lost customers'] as $index=>$label)<label class="metric-card"><span>{{ $label }}</span><input name="data[metrics][{{ $index }}]" value="{{ $data['metrics'][$index] ?? '' }}" aria-label="{{ $label }}" type="{{ is_numeric($data['metrics'][$index] ?? '') || empty($data['metrics'][$index]) ? 'number' : 'text' }}" min="0" step="{{ $index < 2 ? 'any' : 1 }}" inputmode="decimal" placeholder="0" @readonly(!$editable)></label>@endforeach</div></section>@endif
                @foreach(\App\Support\BoardSchema::tables($department) as $key=>$table)
                    @if($key === 'forecast')<x-forecast :rows="$data['tables'][$key]['rows']" :week="$week" :editable="$editable" />
                    @else<section class="module" id="{{ $department }}-{{ $key }}"><div class="module-heading"><h3>{{ $table['title'] }}</h3>@if($key === 'inventory')<label class="counted-at">Counted at<input type="time" name="data[countedAt]" value="{{ $data['countedAt'] ?? '' }}" aria-label="Inventory counted at" @readonly(!$editable)></label>@endif</div><x-board-table :headers="$table['headers']" :rows="$data['tables'][$key]['rows']" :prefix="'data[tables]['.$key.'][rows]'" :label="$table['title']" :table-key="$key" :editable="$editable" />@if($key === 'inventory')<p class="module-note">Closing = Opening + Received − Dispatched − Disposed ± Adjustments</p>@endif</section>@endif
                @endforeach
                </div>
                <noscript>@if($editable)<button type="submit" class="primary-button">Save {{ $title }}</button>@endif</noscript>
            </form>
        </section>
    @endforeach
    </div>
    <section class="handover-section" id="handover"><div class="module-heading"><h3>Handover / blockers / next-day actions</h3><span>Complete before 15:00</span></div><div class="handover-grid">
    @foreach($sections as $department=>$section)
        <section class="handover-department"><h4>{{ $section['title'] }}</h4><x-board-table :headers="['Department','Unfinished item / next action','Responsible person','Due / next update','Status']" :rows="$section['data']['handoverRows']" prefix="data[handoverRows]" :label="$section['title'].' handover'" table-key="handover" :editable="auth()->user()->can('edit-department',$department)" :form="'form-'.$department" /></section>
    @endforeach
    </div>
    @if(count($metadata?->legacy_handovers ?? []))<div class="legacy-handovers"><h4>Shared notes retained from the previous board</h4><x-board-table :headers="['Department','Unfinished item / next action','Responsible person','Due / next update','Status']" :rows="$metadata->legacy_handovers" prefix="legacy" label="Legacy shared handovers" /></div>@endif
    </section>
    <section class="department-discussions" id="discussions"><div class="module-heading"><h3>Department discussions</h3><span>Comments from Admin and HODs</span></div><div class="discussion-grid">
    @foreach($sections as $department=>$section)<section id="comments-{{ $department }}"><div class="discussion-heading"><h4>{{ $section['title'] }}</h4><a data-leave-board href="{{ route('comments.index',[$department,'date'=>$date]) }}">Full discussion →</a></div>@forelse($comments[$department] as $comment)<x-comment-card :comment="$comment" />@empty<p class="discussion-empty">No comments for this day.</p>@endforelse<x-comment-form :department="$department" :date="$date" /></section>@endforeach
    </div></section>
    <footer class="page-footer"><span><b>ATTENDANCE</b> P Present · L Leave · S Sick · O Off · A Absent</span><span><b>TASKS</b> To do / Doing / Done / Hold</span><span>08:00–15:00 · AgroNAT</span></footer>
</main>
</div>
<nav class="mobile-nav" aria-label="Department navigation">@foreach(\App\Support\BoardSchema::DEPARTMENTS as $key=>$title)<a href="#{{ $key }}"><span aria-hidden="true">{{ ['production'=>'▦','operations'=>'☷','sales'=>'↗'][$key] }}</span>{{ $title }}</a>@endforeach<a href="#handover"><span aria-hidden="true">✓</span>Handover</a><a data-leave-board href="{{ route('staff.index') }}"><span aria-hidden="true">♙</span>Staff</a></nav>
@endsection
