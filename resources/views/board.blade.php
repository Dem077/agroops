@extends('layout')
@section('title', \App\Support\BoardSchema::DEPARTMENTS[$selectedDepartment].' · AgroNAT')
@section('content')
@php $sections = [$selectedDepartment => $sections[$selectedDepartment]]; @endphp
<div id="board-stage">
<main class="app-shell board-workspace dashboard-board" id="board-shell" data-board-view="{{ $selectedDepartment }}" @if($productionPage) data-production-calendar @elseif($selectedDepartment === 'sales') data-sales-calendar @endif>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert">{{ $errors->first() }}</div>@endif
    <div class="error-banner" data-save-error role="alert" hidden></div>
    <nav class="board-view-tabs department-pills" aria-label="Departments">
        @foreach(['production'=>'Production', 'sales'=>'Sales', 'operations'=>'Operations'] as $key=>$label)
            <a href="{{ $key === 'production' ? route('production', ['date'=>$date]) : route('board', ['department'=>$key, 'date'=>$date]) }}" data-leave-board @if($selectedDepartment === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if($productionPage || $selectedDepartment === 'sales')<header class="production-page-heading"><div><h1>{{ $productionPage ? 'Harvest calendar' : 'Sales calendar' }}</h1><span>{{ $productionPage ? 'Plan harvests for the next seven days.' : 'Plan orders and customer follow-ups for the next seven days.' }}</span></div></header>@endif
    <div class="department-grid">
    @foreach($sections as $department=>$section)
        @php
            $data = $section['data']; $editable = auth()->user()->can('edit-department', $department); $title = $section['title'];
            $counts = array_fill_keys(['P','L','S','O','A'],0); $total = 0;
            foreach($data['roster']['rows'] as $row) { if(trim($row[0] ?? '') !== '') { $total++; if(array_key_exists($row[1] ?? '',$counts)) $counts[$row[1]]++; } }
        @endphp
        <section class="department {{ $department === 'production' ? 'warehouse' : $department }}" id="{{ $department }}" data-department="{{ $department }}">
            @if($department === 'operations')<header class="department-heading"><h2>{{ $title }}</h2><span class="department-strapline">{{ $editable ? 'Can edit' : 'View only' }}</span><a class="department-directory-action" data-leave-board href="{{ route('staff.index',['department'=>$department]) }}">Staff contacts <span>{{ count($section['staff']) }}</span></a></header>
            @if($department === 'operations')<div class="attendance-summary"><div class="attendance-card total"><b>Total roster</b><strong data-count="total">{{ $total }}</strong></div>@foreach(['P'=>'Present','L'=>'Leave','S'=>'Sick','O'=>'Off','A'=>'Absent'] as $letter=>$meaning)<div class="attendance-card"><b>{{ $meaning }} ({{ $letter }})</b><strong data-count="{{ $letter }}">{{ $counts[$letter] }}</strong></div>@endforeach</div>
            @endif
            @endif
            <form id="form-{{ $department }}" method="post" action="{{ route('board.update',[$date,$department]) }}" data-autosave data-department-form="{{ $department }}" class="department-form" data-editable="{{ $editable ? 'true' : 'false' }}">
                @csrf @method('PUT')<input type="hidden" name="version" value="{{ $section['record']?->version ?? 0 }}">
                @if($productionPage || $department === 'sales')
                    @foreach($data['handoverRows'] as $index=>$row) @foreach($row as $column=>$value)<input type="hidden" name="data[handoverRows][{{ $index }}][{{ $column }}]" value="{{ $value }}">@endforeach @endforeach
                @endif
                @if($productionPage)
                    <x-production-agenda :rows="$data['tables']['forecast']['rows']" :week="$week" :editable="$editable" />
                @elseif($department === 'sales')
                    <x-sales-forecast :orders="$data['tables']['orders']['rows']" :contacts="$data['tables']['contacts']['rows']" :week="$week" :editable="$editable" />
                @endif
                <section class="module module-card roster-module"><div class="module-heading"><h3>{{ $department !== 'operations' ? 'Daily staff schedule' : 'Staff & hourly assignments' }}</h3><span>{{ $department !== 'operations' ? \Carbon\CarbonImmutable::parse($date)->format('D, d M Y').' · 08:00–15:00' : 'Task + location / job ref.' }}</span></div>
                <x-board-table :headers="\App\Support\BoardSchema::rosterHeaders()" :rows="$data['roster']['rows']" prefix="data[roster][rows]" :label="$title.' staff / hourly assignments'" table-key="roster" :editable="$editable" :staff="$section['staff']" /></section>
                <div class="module-list">
                @if($department === 'sales')<section class="module module-card sales-metrics-card"><div class="module-heading"><h3>Today's sales summary</h3></div><div class="metrics-grid">@foreach(['Sales value · MVR','Quantity sold · kg','Buying customers','Orders','Customers contacted','Lost customers'] as $index=>$label)<label class="metric-card"><span>{{ $label }}</span><input name="data[metrics][{{ $index }}]" value="{{ $data['metrics'][$index] ?? '' }}" aria-label="{{ $label }}" type="{{ is_numeric($data['metrics'][$index] ?? '') || empty($data['metrics'][$index]) ? 'number' : 'text' }}" min="0" step="{{ $index < 2 ? 'any' : 1 }}" inputmode="decimal" placeholder="0" @readonly(!$editable)></label>@endforeach</div></section>@endif
                @foreach(\App\Support\BoardSchema::tables($department) as $key=>$table)
                    @php $tableRows = $data['tables'][$key]['rows']; if($department === 'sales') { $tableRows = array_values(array_filter($tableRows, fn($row) => collect($row)->contains(fn($value) => trim((string)$value) !== ''))); } @endphp
                    @if($key === 'forecast')@if($editable)<section class="production-event-editor" hidden><header class="calendar-editor-heading"><h3>Plan a harvest</h3><button type="button" data-close-event-editor aria-label="Close event editor">×</button></header><x-forecast :rows="$data['tables'][$key]['rows']" :week="$week" :editable="$editable" /></section><noscript><style>.production-event-editor[hidden]{display:block}</style></noscript>@endif
                    @else<section class="module module-card {{ $department === 'sales' ? 'sales-planning-module' : '' }}" id="{{ $department }}-{{ $key }}" @if($department === 'sales') data-sales-table="{{ $key }}" @endif><div class="module-heading"><h3>{{ $table['title'] }}</h3>@if($key === 'inventory')<label class="counted-at">Counted at<input type="time" name="data[countedAt]" value="{{ $data['countedAt'] ?? '' }}" aria-label="Inventory counted at" @readonly(!$editable)></label>@endif @if($department === 'sales' && $editable)<button type="button" class="sales-add-row" data-add-sales-row="{{ $key }}" data-plan-date="{{ $date }}">{{ $key === 'orders' ? '+ Add order' : '+ Add follow-up' }}</button>@endif</div>@if($department === 'sales' && $editable)<input type="hidden" name="data[tables][{{ $key }}][rows]" value="" data-sales-empty="{{ $key }}" @disabled(count($tableRows)>0)>@endif<x-board-table :headers="$table['headers']" :rows="$tableRows" :prefix="'data[tables]['.$key.'][rows]'" :label="$table['title']" :table-key="$key" :editable="$editable" :removable="$department === 'sales'" />@if($department === 'sales' && $editable)<template data-sales-row-template="{{ $key }}"><x-board-table :headers="$table['headers']" :rows="[array_fill(0,count($table['headers']),'')]" :indices="['__INDEX__']" :prefix="'data[tables]['.$key.'][rows]'" :label="$table['title']" :table-key="$key" editable removable /></template>@endif
                    @if($key === 'inventory')<p class="module-note">Closing = Opening + Received − Dispatched − Disposed ± Adjustments</p>@endif</section>@endif
                @endforeach
                </div>
                @if($productionPage)<input type="hidden" name="data[note]" value="{{ $data['note'] ?? '' }}">@endif
                <noscript>@if($editable)<button type="submit" class="primary-button">Save {{ $title }}</button>@endif</noscript>
            </form>
            @if($productionPage)<x-production-note :note="$data['note'] ?? ''" :date="$date" :conversation="$productionGroup" />@endif
            <x-schedule-remarks :department="$department" :date="$date" :recipients="$remarkRecipients[$department]" />
        </section>
    @endforeach
    </div>
    @if(!$productionPage)
    @if($selectedDepartment === 'operations')
    <section class="handover-section" id="handover"><div class="module-heading"><h3>Handover / blockers / next-day actions</h3><span>Complete before 15:00</span></div><div class="handover-grid">
    @foreach($sections as $department=>$section)
        <section class="handover-department"><h4>{{ $section['title'] }}</h4><x-board-table :headers="['Department','Unfinished item / next action','Responsible person','Due / next update','Status']" :rows="$section['data']['handoverRows']" prefix="data[handoverRows]" :label="$section['title'].' handover'" table-key="handover" :editable="auth()->user()->can('edit-department',$department)" :form="'form-'.$department" /></section>
    @endforeach
    </div>
    @if(count($metadata?->legacy_handovers ?? []))<div class="legacy-handovers"><h4>Shared notes retained from the previous board</h4><x-board-table :headers="['Department','Unfinished item / next action','Responsible person','Due / next update','Status']" :rows="$metadata->legacy_handovers" prefix="legacy" label="Legacy shared handovers" /></div>@endif
    </section>
    @endif
    <section class="department-discussions" id="discussions"><div class="module-heading"><h3>Department discussions</h3><span>Comments from Admin and HODs</span></div><div class="discussion-grid">
    @foreach($sections as $department=>$section)<section id="comments-{{ $department }}"><div class="discussion-heading"><h4>{{ $section['title'] }}</h4><a data-leave-board href="{{ route('comments.index',[$department,'date'=>$date]) }}">Full discussion →</a></div>@forelse($comments[$department] as $comment)<x-comment-card :comment="$comment" />@empty<p class="discussion-empty">No comments for this day.</p>@endforelse<x-comment-form :department="$department" :date="$date" /></section>@endforeach
    </div></section>
    <footer class="page-footer"><span><b>ATTENDANCE</b> P Present · L Leave · S Sick · O Off · A Absent</span><span><b>TASKS</b> To do / Doing / Done / Hold</span><span>08:00–15:00 · AgroNAT</span></footer>
    @endif
</main>
</div>
@endsection
