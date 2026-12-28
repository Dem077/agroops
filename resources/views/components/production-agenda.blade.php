@props(['rows', 'week'])
<section class="production-agenda" aria-label="Seven-day work forecast">
    <header><h2>Upcoming work</h2><span>Next 7 days</span></header>
    <div class="work-forecast-days" data-work-forecast>
    @foreach($week as $day)
        @php
            $events = [];
            foreach($rows as $row) {
                foreach([3=>'Harvest',4=>'Arrival'] as $column=>$type) {
                    if(substr($row[$column] ?? '',0,10)===$day) { $events[]=['type'=>$type,'crop'=>$row[1] ?? '', 'source'=>$row[0] ?? '', 'kg'=>$row[2] ?? '', 'time'=>$column===4?substr($row[4] ?? '',11,5):'']; }
                }
            }
        @endphp
        <section class="work-forecast-day" data-work-day="{{ $day }}"><h3>{{ \Carbon\CarbonImmutable::parse($day)->format('D, d M') }}</h3><div data-work-events>
        @forelse($events as $event)<article class="work-event"><span class="work-event-type">{{ $event['type'] }} {{ $event['time'] }}</span><strong>{{ $event['crop'] ?: 'Crop to confirm' }}</strong><span>{{ $event['source'] ?: 'Source to confirm' }}{{ $event['kg'] !== '' ? ' · '.$event['kg'].' kg' : '' }}</span></article>@empty<p class="work-day-empty">No work scheduled</p>@endforelse
        </div></section>
    @endforeach
    </div>
</section>
