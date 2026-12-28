@props(['orders', 'contacts', 'week', 'editable' => false])
<section class="production-agenda sales-agenda" data-sales-forecast aria-label="Seven-day sales forecast">
    <header><div><h2>Seven-day sales forecast</h2><p>Planned orders, dispatches and customer follow-ups</p></div><span>{{ \Carbon\CarbonImmutable::parse($week[0])->format('d M') }} – {{ \Carbon\CarbonImmutable::parse($week[6])->format('d M Y') }}</span></header>
    <div class="work-forecast-days">
    @foreach($week as $day)
        @php
            $events = [];
            foreach($orders as $row) {
                if(substr($row[2] ?? '',0,10)===$day) { $events[]=['type'=>'Dispatch','customer'=>$row[0] ?? '', 'detail'=>$row[1] ?? '', 'owner'=>$row[3] ?? '', 'status'=>$row[4] ?? '', 'time'=>substr($row[2] ?? '',11,5)]; }
            }
            foreach($contacts as $row) {
                if(substr($row[5] ?? '',0,10)===$day) { $events[]=['type'=>'Follow-up','customer'=>$row[0] ?? '', 'detail'=>$row[3] ?? '', 'owner'=>$row[4] ?? '', 'status'=>$row[2] ?? '', 'time'=>substr($row[5] ?? '',11,5)]; }
            }
        @endphp
        <section class="work-forecast-day {{ $day === now()->format('Y-m-d') ? 'is-today' : '' }}" data-sales-day="{{ $day }}"><h3>{{ \Carbon\CarbonImmutable::parse($day)->format('D, d M') }}</h3><div data-sales-events>
        @forelse($events as $event)<article class="work-event"><span class="work-event-type">{{ $event['type'] }} {{ $event['time'] }}</span><strong>{{ $event['customer'] ?: 'Customer to confirm' }}</strong><span>{{ $event['detail'] ?: 'Details to confirm' }}</span><span>{{ $event['owner'] ?: 'Unassigned' }} · {{ $event['status'] ?: 'Planned' }}</span></article>@empty<p class="work-day-empty">No sales activity planned</p>@endforelse
        </div>@if($editable)<div class="sales-calendar-actions"><button type="button" class="calendar-add-event" data-sales-plan-kind="orders" data-sales-plan-day="{{ $day }}">+ Plan order</button><button type="button" class="calendar-add-event" data-sales-plan-kind="contacts" data-sales-plan-day="{{ $day }}">+ Follow-up</button></div>@endif</section>
    @endforeach
    </div>
</section>
