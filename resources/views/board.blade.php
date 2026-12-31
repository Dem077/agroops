@extends('layout')
@section('title', \App\Support\BoardSchema::DEPARTMENTS[$selectedDepartment].' · AgroNAT')
@section('content')
@php $sections = [$selectedDepartment => $sections[$selectedDepartment]]; @endphp
<div id="board-stage">
<main class="app-shell board-workspace dashboard-board" id="board-shell" data-board-view="{{ $selectedDepartment }}" @if($productionPage) data-production-calendar @elseif($selectedDepartment === 'sales') data-sales-calendar @else data-operations-calendar @endif>
    @if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="error-banner" role="alert">{{ $errors->first() }}</div>@endif
    <div class="error-banner" data-save-error role="alert" hidden></div>
    <nav class="board-view-tabs department-pills" aria-label="Departments">
        @foreach(['production'=>'Production', 'sales'=>'Sales', 'operations'=>'Operations'] as $key=>$label)
            <a href="{{ $key === 'production' ? route('production', ['date'=>$date]) : route('board', ['department'=>$key, 'date'=>$date]) }}" data-leave-board @if($selectedDepartment === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <header class="production-page-heading"><div><h1>{{ ['production'=>'Harvest calendar', 'sales'=>'Sales calendar', 'operations'=>'Operations calendar'][$selectedDepartment] }}</h1><span>{{ ['production'=>'Plan harvests for the next seven days.', 'sales'=>'Plan orders and customer follow-ups for the next seven days.', 'operations'=>'Plan department work for the next seven days.'][$selectedDepartment] }}</span></div></header>
    <x-admin-instructions :instructions="$adminInstructions" :department="$selectedDepartment" />
    <div class="department-grid">
    @foreach($sections as $department=>$section)
        @php
            $data = $section['data']; $editable = auth()->user()->can('edit-department', $department); $title = $section['title'];
            $scheduleEditable = auth()->user()->can('edit-schedule', $department);
            $formEditable = $editable || $scheduleEditable;
            $counts = array_fill_keys(['P','L','S','O','A'],0); $total = 0;
            foreach($data['roster']['rows'] as $row) { if(trim($row[0] ?? '') !== '') { $total++; if(array_key_exists($row[1] ?? '',$counts)) $counts[$row[1]]++; } }
        @endphp
        <section class="department {{ $department === 'production' ? 'warehouse' : $department }}" id="{{ $department }}" data-department="{{ $department }}">
            <form id="form-{{ $department }}" method="post" action="{{ route($editable ? 'board.update' : 'board.schedule',[$date,$department]) }}" data-autosave data-department-form="{{ $department }}" class="department-form" data-editable="{{ $formEditable ? 'true' : 'false' }}">
                @csrf @method('PUT')<input type="hidden" name="version" value="{{ $section['record']?->version ?? 0 }}">
                @if($formEditable)<div class="board-save-actions"><span data-form-save-status role="status" aria-live="polite">All changes saved</span><button type="submit" class="primary-button" data-save-button>Save changes</button></div>@endif
                    @foreach($data['handoverRows'] as $index=>$row) @foreach($row as $column=>$value)<input type="hidden" name="data[handoverRows][{{ $index }}][{{ $column }}]" value="{{ $value }}">@endforeach @endforeach
                @if($productionPage)
                    <x-production-agenda :rows="$data['tables']['forecast']['rows']" :week="$week" :editable="$editable" />
                @elseif($department === 'sales')
                    <x-sales-forecast :orders="$data['tables']['orders']['rows']" :contacts="$data['tables']['contacts']['rows']" :week="$week" :editable="$editable" />
                @else
                    <x-operations-forecast :rows="$data['tables']['work']['rows']" :week="$week" :editable="$editable" />
                @endif
                <section class="module module-card roster-module"><div class="module-heading"><h3>Daily staff schedule</h3><span>{{ \Carbon\CarbonImmutable::parse($date)->format('D, d M Y').' · 08:00–15:00' }}</span></div>
                <x-board-table :headers="\App\Support\BoardSchema::rosterHeaders()" :rows="$data['roster']['rows']" prefix="data[roster][rows]" :label="$title.' staff / hourly assignments'" table-key="roster" :editable="$scheduleEditable" :staff="$section['staff']" :remark-accounts="$remarkAccounts[$department]" /></section>
                <div class="module-list">
                @if($department === 'sales')<x-sales-summary :metrics="$data['metrics']" :editable="$editable" :date="$date" /><x-sales-charts :analytics="$salesAnalytics" :date="$date" />@endif
                @foreach(\App\Support\BoardSchema::tables($department) as $key=>$table)
                    @php $tableRows = $data['tables'][$key]['rows']; if($department === 'sales') { $tableRows = array_values(array_filter($tableRows, fn($row) => collect($row)->contains(fn($value) => trim((string)$value) !== ''))); } @endphp
                    @if($table['records'] ?? false)
                        <x-department-records :department="$department" :table="$table" :table-key="$key" :rows="$tableRows" :editable="$editable" :date="$date" />
                    @elseif($department === 'operations' && $key === 'work')
                        @if($editable)<section class="module module-card sales-planning-module sales-plan-editor" data-sales-table="work" hidden><div class="module-heading"><h3>Plan operations work</h3><button type="button" class="sales-add-row" data-add-sales-row="work" data-plan-date="{{ $date }}">+ Add task</button><button type="button" class="sales-editor-close" data-close-sales-editor aria-label="Close plan editor">×</button></div><input type="hidden" name="data[tables][work][rows]" value="" data-sales-empty="work" @disabled(count($tableRows)>0)><x-board-table :headers="$table['headers']" :rows="$tableRows" prefix="data[tables][work][rows]" label="Operations work plan" table-key="work" editable removable /><template data-sales-row-template="work"><x-board-table :headers="$table['headers']" :rows="[array_fill(0,6,'')]" :indices="['__INDEX__']" prefix="data[tables][work][rows]" label="Operations work plan" table-key="work" editable removable /></template></section>@endif
                    @elseif($key === 'forecast')@if($editable)<section class="production-event-editor" hidden><header class="calendar-editor-heading"><h3>Plan a harvest</h3><button type="button" data-close-event-editor aria-label="Close event editor">×</button></header><x-forecast :rows="$data['tables'][$key]['rows']" :week="$week" :editable="$editable" /></section><noscript><style>.production-event-editor[hidden]{display:block}</style></noscript>@endif
                    @else
                    @if($department !== 'sales' || $editable)
                    <section class="module module-card {{ $department === 'sales' ? 'sales-planning-module sales-plan-editor' : '' }}" id="{{ $department }}-{{ $key }}" @if($department === 'sales') data-sales-table="{{ $key }}" hidden @elseif($department === 'operations') data-operations-record hidden @endif><div class="module-heading"><h3>{{ $table['title'] }}</h3>@if($key === 'inventory')<label class="counted-at">Counted at<input type="time" name="data[countedAt]" value="{{ $data['countedAt'] ?? '' }}" aria-label="Inventory counted at" @readonly(!$editable)></label>@endif @if($department === 'sales' && $editable)<button type="button" class="sales-add-row" data-add-sales-row="{{ $key }}" data-plan-date="{{ $date }}">{{ $key === 'orders' ? '+ Add order' : '+ Add follow-up' }}</button><button type="button" class="sales-editor-close" data-close-sales-editor aria-label="Close plan editor">×</button>@endif</div>@if($department === 'sales' && $editable)<input type="hidden" name="data[tables][{{ $key }}][rows]" value="" data-sales-empty="{{ $key }}" @disabled(count($tableRows)>0)>@endif<x-board-table :headers="$table['headers']" :rows="$tableRows" :prefix="'data[tables]['.$key.'][rows]'" :label="$table['title']" :table-key="$key" :editable="$editable" :removable="$department === 'sales'" />@if($department === 'sales' && $editable)<template data-sales-row-template="{{ $key }}"><x-board-table :headers="$table['headers']" :rows="[array_fill(0,count($table['headers']),'')]" :indices="['__INDEX__']" :prefix="'data[tables]['.$key.'][rows]'" :label="$table['title']" :table-key="$key" editable removable /></template>@endif
                    @if($key === 'inventory')<p class="module-note">Closing = Opening + Received − Dispatched − Disposed ± Adjustments</p>@endif</section>
                    @endif
                    @endif
                @endforeach
                </div>
                @if($department === 'operations')<button type="button" class="operations-records-toggle" data-toggle-operations-records aria-expanded="false">Inventory &amp; daily records</button>@endif
                <input type="hidden" name="data[note]" value="{{ $data['note'] ?? '' }}">
                @if($formEditable)<div class="board-save-actions"><button type="submit" class="primary-button" data-save-button>Save changes</button></div>@endif
            </form>
            <x-department-note :department="$department" :note="$data['note'] ?? ''" :date="$date" :conversation="$productionGroup" />
            <x-schedule-remarks :department="$department" :date="$date" :recipients="$remarkRecipients[$department]" />
        </section>
    @endforeach
    </div>
</main>
</div>
@endsection
