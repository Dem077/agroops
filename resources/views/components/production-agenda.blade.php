@props(['rows', 'week', 'editable' => false])
<section class="production-agenda" aria-label="Seven-day work forecast">
    <header><div><h2>Seven-day harvest calendar</h2><p>Harvest plans for each day</p></div><span>{{ \Carbon\CarbonImmutable::parse($week[0])->format('d M') }} – {{ \Carbon\CarbonImmutable::parse($week[6])->format('d M Y') }}</span></header>
    <div class="work-forecast-days" data-work-forecast>
    @foreach($week as $day)
        @php
            $events = [];
            foreach($rows as $row) {
                foreach([3=>'Harvest'] as $column=>$type) {
                    if(substr($row[$column] ?? '',0,10)===$day) { $events[]=['type'=>$type,'crop'=>$row[1] ?? '', 'source'=>$row[0] ?? '', 'kg'=>$row[2] ?? '', 'time'=>$column===4?substr($row[4] ?? '',11,5):'']; }
                }
            }
        @endphp
        <section class="work-forecast-day {{ $day === now()->format('Y-m-d') ? 'is-today' : '' }}" data-work-day="{{ $day }}"><h3>{{ \Carbon\CarbonImmutable::parse($day)->format('D, d M') }}</h3><div data-work-events>
        @forelse($events as $event)<article class="work-event"><span class="work-event-type">{{ $event['type'] }} {{ $event['time'] }}</span><strong>{{ $event['crop'] ?: 'Crop to confirm' }}</strong><span>{{ $event['source'] ?: 'Source to confirm' }}{{ $event['kg'] !== '' ? ' · '.$event['kg'].' kg' : '' }}</span></article>@empty<p class="work-day-empty">No harvest scheduled</p>@endforelse
        </div>@if($editable)<button type="button" class="calendar-add-event" data-plan-day="{{ $day }}">+ Plan harvest</button>@endif</section>
    @endforeach
    </div>
</section>
