@props(['rows', 'week', 'editable'])
@php
    $headers = \App\Support\BoardSchema::tables('production')['forecast']['headers'];
    $entries = collect($rows)->map(fn($row,$index) => ['row'=>$row,'index'=>$index])->filter(fn($entry) => collect($entry['row'])->contains(fn($value) => trim($value ?? '') !== ''));
    $other = $entries->filter(fn($entry) => !in_array(\App\Support\BoardSchema::scheduledDate($entry['row']), $week));
@endphp
<section class="module module-card forecast-schedule" data-forecast>
    <div class="module-heading forecast-title"><div><h3>Harvest &amp; arrivals</h3><p>Seven-day schedule</p></div><span>{{ \Carbon\CarbonImmutable::parse($week[0])->format('d M') }} – {{ \Carbon\CarbonImmutable::parse($week[6])->format('d M') }}</span></div>
    <input type="hidden" name="data[tables][forecast][rows]" value="" data-empty-forecast @disabled($entries->isNotEmpty())>
    <div class="forecast-week" role="tablist" aria-label="Seven-day arrivals">
    @foreach($week as $day)
        @php $count=$entries->filter(fn($entry)=>\App\Support\BoardSchema::scheduledDate($entry['row'])===$day)->count(); @endphp
        <button type="button" role="tab" id="forecast-tab-{{ $day }}" data-forecast-select="{{ $day }}" aria-controls="forecast-panel-{{ $day }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}"><span>{{ \Carbon\CarbonImmutable::parse($day)->format('D') }}</span><strong>{{ \Carbon\CarbonImmutable::parse($day)->format('d') }}</strong><small data-forecast-tab-count="{{ $day }}">{{ $count ? $count.' planned' : '—' }}</small></button>
    @endforeach
    </div>
    <div class="forecast-days">
    @foreach($week as $day)
        @php $matches=$entries->filter(fn($entry)=>\App\Support\BoardSchema::scheduledDate($entry['row'])===$day); @endphp
        <div class="forecast-day" data-forecast-day="{{ $day }}" role="tabpanel" id="forecast-panel-{{ $day }}" aria-labelledby="forecast-tab-{{ $day }}" @if(!$loop->first) hidden @endif>
            <div class="forecast-day-heading"><div><strong>{{ \Carbon\CarbonImmutable::parse($day)->format('l, d M') }}</strong><span data-forecast-total>{{ $matches->count() }} arrivals · {{ $matches->sum(fn($entry)=>is_numeric($entry['row'][2]??'')?(float)$entry['row'][2]:0) }} kg</span></div>@if($editable)<button type="button" class="forecast-add" data-add-arrival="{{ $day }}">+ Add arrival</button>@endif</div>
            <div data-forecast-table @if($matches->isEmpty()) hidden @endif><x-board-table :headers="$headers" :rows="$matches->pluck('row')->values()->all()" :indices="$matches->pluck('index')->values()->all()" prefix="data[tables][forecast][rows]" :label="'Arrivals '.$day" table-key="forecast" :editable="$editable" forecast /></div>
            <div class="forecast-empty" @if($matches->isNotEmpty()) hidden @endif><x-chat-icon name="calendar"/><strong>No arrivals scheduled</strong><span>{{ $editable ? 'Add an arrival to plan this day.' : 'Scheduled deliveries will appear here.' }}</span></div>
        </div>
    @endforeach
    </div>
    <div class="forecast-other" data-forecast-day="other" @if($other->isEmpty()) hidden @endif><div class="module-heading"><h3>Outside this week / undated</h3></div><div data-forecast-table><x-board-table :headers="$headers" :rows="$other->pluck('row')->values()->all()" :indices="$other->pluck('index')->values()->all()" prefix="data[tables][forecast][rows]" label="Other arrivals" table-key="forecast" :editable="$editable" forecast /></div></div>
    @if($editable)<template data-forecast-template><x-board-table :headers="$headers" :rows="[array_fill(0,6,'')]" :indices="['__INDEX__']" prefix="data[tables][forecast][rows]" label="New arrival" table-key="forecast" editable forecast /></template>@endif
    <noscript><style>.forecast-day[hidden]{display:block}</style></noscript>
</section>
