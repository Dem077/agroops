@props(['rows', 'week', 'editable'])
@php
    $headers = \App\Support\BoardSchema::tables('production')['forecast']['headers'];
    $entries = collect($rows)->map(fn($row,$index) => ['row'=>$row,'index'=>$index])->filter(fn($entry) => collect($entry['row'])->contains(fn($value) => trim($value ?? '') !== ''));
    $other = $entries->filter(fn($entry) => !in_array(\App\Support\BoardSchema::scheduledDate($entry['row']), $week));
@endphp
<section class="module forecast-schedule" data-forecast>
    <div class="module-heading"><h3>Seven-day harvest / arrivals schedule</h3><span>{{ \Carbon\CarbonImmutable::parse($week[0])->format('d M') }} – {{ \Carbon\CarbonImmutable::parse($week[6])->format('d M') }}</span></div>
    <input type="hidden" name="data[tables][forecast][rows]" value="" data-empty-forecast @disabled($entries->isNotEmpty())>
    <div class="forecast-days">
    @foreach($week as $day)
        @php
            $matches = $entries->filter(fn($entry) => \App\Support\BoardSchema::scheduledDate($entry['row']) === $day);
        @endphp
        <div class="forecast-day" data-forecast-day="{{ $day }}">
            <div class="forecast-day-heading"><strong>{{ \Carbon\CarbonImmutable::parse($day)->format('D d M') }}</strong><span data-forecast-total>{{ $matches->count() }} arrivals · {{ $matches->sum(fn($entry) => is_numeric($entry['row'][2] ?? '') ? (float)$entry['row'][2] : 0) }} kg</span>@if($editable)<button type="button" class="forecast-add" data-add-arrival="{{ $day }}">+ Add arrival</button>@endif</div>
            <div data-forecast-table @if($matches->isEmpty()) hidden @endif><x-board-table :headers="$headers" :rows="$matches->pluck('row')->values()->all()" :indices="$matches->pluck('index')->values()->all()" prefix="data[tables][forecast][rows]" :label="'Arrivals '.$day" table-key="forecast" :editable="$editable" forecast /></div>
            <p class="forecast-empty" @if($matches->isNotEmpty()) hidden @endif>No arrivals scheduled</p>
        </div>
    @endforeach
    </div>
    <div class="forecast-other" data-forecast-day="other" @if($other->isEmpty()) hidden @endif>
        <div class="module-heading"><h3>Unscheduled / outside these seven days</h3></div>
        <div data-forecast-table><x-board-table :headers="$headers" :rows="$other->pluck('row')->values()->all()" :indices="$other->pluck('index')->values()->all()" prefix="data[tables][forecast][rows]" label="Other arrivals" table-key="forecast" :editable="$editable" forecast /></div>
    </div>
    @if($editable)<template data-forecast-template><x-board-table :headers="$headers" :rows="[array_fill(0,6,'')]" :indices="['__INDEX__']" prefix="data[tables][forecast][rows]" label="New arrival" table-key="forecast" editable forecast /></template>@endif
    <p class="module-note">Arrivals appear under their arrival date. Harvest date is used if no arrival date is entered.</p>
</section>
