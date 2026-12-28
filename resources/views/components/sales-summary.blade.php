@props(['metrics', 'editable', 'date'])
@php
    $items = [
        ['label'=>'Sales value', 'unit'=>'MVR', 'aria'=>'Sales value · MVR'],
        ['label'=>'Quantity sold', 'unit'=>'kg', 'aria'=>'Quantity sold · kg'],
        ['label'=>'Buying customers', 'unit'=>'', 'aria'=>'Buying customers'],
        ['label'=>'Orders', 'unit'=>'', 'aria'=>'Orders'],
        ['label'=>'Customers contacted', 'unit'=>'', 'aria'=>'Customers contacted'],
        ['label'=>'Lost customers', 'unit'=>'', 'aria'=>'Lost customers'],
    ];
@endphp
<section class="module module-card sales-metrics-card sales-summary" aria-labelledby="sales-summary-title">
    <div class="module-heading"><h3 id="sales-summary-title">Today's sales summary</h3><span>{{ \Carbon\CarbonImmutable::parse($date)->format('d M Y') }}</span></div>
    <div class="metrics-grid">
    @foreach($items as $index=>$item)
        @php
            $raw = (string)($metrics[$index] ?? '');
            $numeric = is_numeric($raw) && is_finite((float)$raw);
            $display = $raw === '' ? '0' : ($numeric ? number_format((float)$raw, $index < 2 ? 2 : 0) : $raw);
        @endphp
        <article class="metric-card">
            <div class="sales-metric-heading"><span class="sales-metric-label" id="sales-metric-label-{{ $index }}">{{ $item['label'] }}</span>@if($item['unit'])<span class="sales-metric-unit">{{ $item['unit'] }}</span>@endif</div>
            @if($editable)
                <input name="data[metrics][{{ $index }}]" value="{{ $raw }}" aria-label="{{ $item['aria'] }}" type="{{ $numeric || $raw === '' ? 'number' : 'text' }}" min="0" step="{{ $index < 2 ? 'any' : 1 }}" inputmode="{{ $index < 2 ? 'decimal' : 'numeric' }}" placeholder="0">
            @else
                <strong class="sales-metric-value">{{ $display }}</strong>
            @endif
        </article>
    @endforeach
    </div>
</section>
