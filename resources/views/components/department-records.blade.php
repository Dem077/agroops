@props(['table', 'tableKey', 'rows', 'editable', 'date', 'department'])
@php
    $centre = in_array($tableKey, ['centreInventory','centreSales']);
    $owner = \App\Support\BoardSchema::DEPARTMENTS[$department];
    $empty = [
        'islandRequests' => ['No Gaadhoo requests yet', 'Record a food order, purchase request, electricity bill or fuel request, then track its status.'],
        'coordinatorLog' => ['No communications logged yet', 'Record who you spoke with, their island and designation, the topic discussed and the details.'],
        'islandPrices' => ['No crop prices recorded yet', 'Choose an island and crop, then enter its selling price in MVR per kg or per piece.'],
        'centreInventory' => ['No centre stock recorded yet', 'Choose a distribution centre and crop, then enter opening stock and stock movements. Closing stock is calculated for you.'],
        'centreSales' => ['No centre sales recorded yet', 'Choose a distribution centre and crop, then enter the quantity sold and unit price. The sale total is calculated for you.'],
    ][$tableKey];
@endphp
<section class="department-records module-card" data-record-section="{{ $tableKey }}" data-record-empty-label="{{ $empty[0] }}" data-record-date="{{ $date }}" aria-labelledby="records-{{ $tableKey }}">
    <header class="record-section-heading"><div><h2 id="records-{{ $tableKey }}">{{ $table['title'] }}</h2><p>{{ ['centreInventory'=>'Stock by centre and crop · '.$date, 'centreSales'=>'Daily sales by centre and crop · '.$date, 'islandRequests'=>'Food, purchasing, electricity and fuel', 'coordinatorLog'=>'Keep a record of conversations with island coordinators', 'islandPrices'=>'Selling prices by island, crop and unit'][$tableKey] }}</p></div>@if($editable)<button type="button" class="record-add" data-record-add-header data-add-record="{{ $tableKey }}">+ {{ $table['add'] }}</button>@else<span class="record-view-only">View only</span>@endif</header>
    @if($centre)<div class="record-centre-toolbar"><label>Distribution centre<select data-record-filter aria-label="Filter {{ $table['title'] }}"><option value="">All distribution centres</option>@foreach(\App\Support\BoardSchema::CENTRES as $name)<option>{{ $name }}</option>@endforeach</select></label><div class="record-total"><span>{{ $tableKey === 'centreSales' ? 'Sales value' : 'Stock records' }}</span><strong data-record-total>—</strong></div></div>@endif
    @if($tableKey === 'centreSales')<p class="record-help">Centre sales are tracked separately from the main sales summary. Choose a centre in Sales trends to view its monthly performance.</p>@endif
    @if($tableKey === 'centreInventory')<p class="record-help">Closing stock = opening + received − dispatched − disposed ± adjustment. Choose kg or piece for each crop. New days start from the last recorded closing stock.</p>@endif
    @if($editable)<input type="hidden" name="data[tables][{{ $tableKey }}][rows]" value="" data-record-empty @disabled(count($rows)>0)>@endif
    <div data-record-rows>
        <x-board-table :headers="$table['headers']" :rows="$rows" :prefix="'data[tables]['.$tableKey.'][rows]'" :label="$table['title']" :table-key="$tableKey" :editable="$editable" :empty-message="$empty[0]" />
    </div>
    <p class="record-entry-guidance">@if($editable)Use <strong>{{ $table['add'] }}</strong> to add a row. Changes save automatically.@else The {{ $owner }} team or an administrator adds entries here. Your account can view saved entries.@endif</p>
    <p class="record-filter-empty" data-record-filter-empty hidden>No records for this centre on this date.</p>
    @if($editable)<template data-record-template><x-board-table :headers="$table['headers']" :rows="[array_fill(0,count($table['headers']),'')]" :indices="['__INDEX__']" :prefix="'data[tables]['.$tableKey.'][rows]'" :label="$table['title']" :table-key="$tableKey" editable /></template>@endif
</section>
