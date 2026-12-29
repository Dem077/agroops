@props(['rows', 'week', 'editable' => false])
<section class="production-agenda operations-agenda" data-operations-forecast aria-label="Seven-day operations forecast">
    <header><div><h2>Seven-day operations forecast</h2><p>Planned duties, logistics and department work</p></div><span>{{ \Carbon\CarbonImmutable::parse($week[0])->format('d M') }} – {{ \Carbon\CarbonImmutable::parse($week[6])->format('d M Y') }}</span></header>
    <div class="work-forecast-days">
    @foreach($week as $day)
        @php $tasks = collect($rows)->filter(fn($row) => substr($row[2] ?? '',0,10)===$day); @endphp
        <section class="work-forecast-day {{ $day === now()->format('Y-m-d') ? 'is-today' : '' }}" data-operations-day="{{ $day }}"><h3>{{ \Carbon\CarbonImmutable::parse($day)->format('D, d M') }}</h3><div data-operations-events>
        @forelse($tasks as $row)<article class="work-event"><span class="work-event-type">{{ $row[1] ?: 'Operations' }} {{ substr($row[2] ?? '',11,5) }}</span><strong>{{ $row[0] ?: 'Task to confirm' }}</strong><span>{{ $row[3] ?: 'Unassigned' }} · {{ $row[4] ?: 'To do' }}</span>@if($row[5] ?? '')<span>{{ $row[5] }}</span>@endif</article>@empty<p class="work-day-empty">No operations work planned</p>@endforelse
        </div>@if($editable)<button type="button" class="calendar-add-event" data-operations-plan-day="{{ $day }}">+ Plan task</button>@endif</section>
    @endforeach
    </div>
</section>
