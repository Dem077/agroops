@extends('layout')
@section('title', $productionPage ? 'Production calendar · AgroNAT' : 'Overview · AgroNAT')
@section('content')
@php $productionSection = $sections['production']; $sections = array_filter($sections, fn($section, $key) => $productionPage ? $key === 'production' : $key !== 'production', ARRAY_FILTER_USE_BOTH); @endphp
<div id="board-stage">
<main class="app-shell board-workspace dashboard-board" id="board-shell" @if($productionPage) data-production-calendar @endif>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert">{{ $errors->first() }}</div>@endif
    <div class="error-banner" data-save-error role="alert" hidden></div>
    @if($productionPage)
    <header class="production-page-heading"><div><p>Production planning</p><h1>Harvest &amp; arrivals</h1><span>Plan harvests and deliveries for the next seven days.</span></div><a href="{{ route('board') }}" data-leave-board>Overview</a></header>
    @else
    <nav class="board-view-tabs" aria-label="Department views"><button type="button" data-board-section="all" aria-pressed="true">Overview</button><a href="{{ route('production') }}" data-leave-board>Production calendar</a>@foreach(['operations'=>'Operations','sales'=>'Sales'] as $key=>$title)<button type="button" data-board-section="{{ $key }}" aria-pressed="false">{{ $title }}</button>@endforeach<button type="button" data-board-section="handover" aria-pressed="false">Handover</button></nav>
    @endif
    @if(!$productionPage)
    <aside class="production-shared-update"><div><h2>From Production</h2><p>{{ ($productionSection['data']['note'] ?? '') ?: 'Harvest planning, arrivals and handover updates.' }}</p></div><a href="{{ route('production') }}" data-leave-board>Calendar &amp; handover →</a></aside>
    @endif
    <div class="department-grid">
    @foreach($sections as $department=>$section)
        @php
            $data = $section['data']; $editable = auth()->user()->can('edit-department', $department); $title = $section['title'];
            $counts = array_fill_keys(['P','L','S','O','A'],0); $total = 0;
            foreach($data['roster']['rows'] as $row) { if(trim($row[0] ?? '') !== '') { $total++; if(array_key_exists($row[1] ?? '',$counts)) $counts[$row[1]]++; } }
        @endphp
        <section class="department {{ $department === 'production' ? 'warehouse' : $department }}" id="{{ $department }}" data-department="{{ $department }}">
            @if(!$productionPage)<header class="department-heading"><h2>{{ $title }}</h2><span class="department-strapline">{{ $editable ? 'Can edit' : 'View only' }}</span><a class="department-directory-action" data-leave-board href="{{ route('staff.index',['department'=>$department]) }}">Staff contacts <span>{{ count($section['staff']) }}</span></a></header>
            <div class="attendance-summary"><div class="attendance-card total"><b>Total roster</b><strong data-count="total">{{ $total }}</strong></div>@foreach(['P'=>'Present','L'=>'Leave','S'=>'Sick','O'=>'Off','A'=>'Absent'] as $letter=>$meaning)<div class="attendance-card"><b>{{ $meaning }} ({{ $letter }})</b><strong data-count="{{ $letter }}">{{ $counts[$letter] }}</strong></div>@endforeach</div>
            @endif
            <form id="form-{{ $department }}" method="post" action="{{ route('board.update',[$date,$department]) }}" data-autosave data-department-form="{{ $department }}" class="department-form" data-editable="{{ $editable ? 'true' : 'false' }}">
                @csrf @method('PUT')<input type="hidden" name="version" value="{{ $section['record']?->version ?? 0 }}">
                @if($productionPage)
                    @foreach(['roster'=>$data['roster']['rows']] as $key=>$rows)
                        @foreach($rows as $index=>$row) @foreach($row as $column=>$value)<input type="hidden" name="data[{{ $key }}]{{ $key === 'roster' ? '[rows]' : '' }}[{{ $index }}][{{ $column }}]" value="{{ $value }}">@endforeach @endforeach
                    @endforeach
                @else
                <section class="module module-card roster-module"><div class="module-heading"><h3>Staff & hourly assignments</h3><span>Task + location / job ref.</span></div>
                <x-board-table :headers="\App\Support\BoardSchema::rosterHeaders()" :rows="$data['roster']['rows']" prefix="data[roster][rows]" :label="$title.' staff / hourly assignments'" table-key="roster" :editable="$editable" :staff="$section['staff']" /></section>
                @endif
                <div class="module-list">
                @if($department === 'sales')<section class="module module-card sales-metrics-card"><div class="module-heading"><h3>Today's sales summary</h3></div><div class="metrics-grid">@foreach(['Sales value · MVR','Quantity sold · kg','Buying customers','Orders','Customers contacted','Lost customers'] as $index=>$label)<label class="metric-card"><span>{{ $label }}</span><input name="data[metrics][{{ $index }}]" value="{{ $data['metrics'][$index] ?? '' }}" aria-label="{{ $label }}" type="{{ is_numeric($data['metrics'][$index] ?? '') || empty($data['metrics'][$index]) ? 'number' : 'text' }}" min="0" step="{{ $index < 2 ? 'any' : 1 }}" inputmode="decimal" placeholder="0" @readonly(!$editable)></label>@endforeach</div></section>@endif
                @foreach(\App\Support\BoardSchema::tables($department) as $key=>$table)
                    @if($key === 'forecast')<x-forecast :rows="$data['tables'][$key]['rows']" :week="$week" :editable="$editable" />
                    @else<section class="module module-card" id="{{ $department }}-{{ $key }}"><div class="module-heading"><h3>{{ $table['title'] }}</h3>@if($key === 'inventory')<label class="counted-at">Counted at<input type="time" name="data[countedAt]" value="{{ $data['countedAt'] ?? '' }}" aria-label="Inventory counted at" @readonly(!$editable)></label>@endif</div><x-board-table :headers="$table['headers']" :rows="$data['tables'][$key]['rows']" :prefix="'data[tables]['.$key.'][rows]'" :label="$table['title']" :table-key="$key" :editable="$editable" />@if($key === 'inventory')<p class="module-note">Closing = Opening + Received − Dispatched − Disposed ± Adjustments</p>@endif</section>@endif
                @endforeach
                </div>
                @if($productionPage)
                    <x-production-agenda :rows="$data['tables']['forecast']['rows']" :week="$week" />
                    <section class="module module-card production-note"><div class="module-heading"><h3>Production note</h3><span>Shared with all departments</span></div>
                        @if($editable)<label class="production-note-field"><span class="sr-only">Production note for all staff</span><textarea name="data[note]" rows="4" maxlength="10000" placeholder="Share harvest updates, delivery changes or instructions for other departments…">{{ $data['note'] ?? '' }}</textarea></label>@else<p class="production-note-text">{{ ($data['note'] ?? '') ?: 'No production note shared yet.' }}</p>@endif
                    </section>
                    <section class="module module-card production-handover" id="production-handover"><div class="module-heading"><h3>Production handover</h3><span>Unfinished work &amp; next steps</span></div><x-board-table :headers="['Department','Unfinished item / next action','Responsible person','Due / next update','Status']" :rows="$data['handoverRows']" prefix="data[handoverRows]" label="Production handover" table-key="handover" :editable="$editable" /></section>
                @endif
                <noscript>@if($editable)<button type="submit" class="primary-button">Save {{ $title }}</button>@endif</noscript>
            </form>
        </section>
    @endforeach
    </div>
    @if(!$productionPage)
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
    @endif
</main>
</div>
@endsection
