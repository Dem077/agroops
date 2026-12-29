@props(['table', 'tableKey', 'rows', 'editable', 'date'])
@php $centre = in_array($tableKey, ['centreInventory','centreSales']); @endphp
<section class="department-records module-card" data-record-section="{{ $tableKey }}" data-record-date="{{ $date }}" aria-labelledby="records-{{ $tableKey }}">
    <header class="record-section-heading"><div><h2 id="records-{{ $tableKey }}">{{ $table['title'] }}</h2><p>{{ ['centreInventory'=>'Stock by centre and crop · '.$date, 'centreSales'=>'Daily sales by centre and crop · '.$date, 'islandRequests'=>'Food, purchasing, electricity and fuel', 'coordinatorLog'=>'Keep a record of conversations with island coordinators', 'islandPrices'=>'Selling prices by island, crop and unit'][$tableKey] }}</p></div>@if($editable)<button type="button" class="record-add" data-add-record="{{ $tableKey }}">+ {{ $table['add'] }}</button>@endif</header>
    @if($centre)<div class="record-centre-toolbar"><label>Distribution centre<select data-record-filter aria-label="Filter {{ $table['title'] }}"><option value="">All distribution centres</option>@foreach(\App\Support\BoardSchema::CENTRES as $name)<option>{{ $name }}</option>@endforeach</select></label><div class="record-total"><span>{{ $tableKey === 'centreSales' ? 'Sales value' : 'Stock records' }}</span><strong data-record-total>—</strong></div></div>@endif
    @if($tableKey === 'centreSales')<p class="record-help">Centre sales are tracked separately from the main sales summary. Choose a centre in Sales trends to view its monthly performance.</p>@endif
    @if($tableKey === 'centreInventory')<p class="record-help">Closing stock = opening + received − dispatched − disposed ± adjustment. Choose kg or piece for each crop. New days start from the last recorded closing stock.</p>@endif
    @if($editable)<input type="hidden" name="data[tables][{{ $tableKey }}][rows]" value="" data-record-empty @disabled(count($rows)>0)>@endif
    <div data-record-rows>
    <x-board-table :headers="$table['headers']" :rows="$rows" :prefix="'data[tables]['.$tableKey.'][rows]'" :label="$table['title']" :table-key="$tableKey" :editable="$editable" />
    </div>
    <p class="record-filter-empty" data-record-filter-empty hidden>No records for this centre on this date.</p>
    @if($editable)<template data-record-template><x-board-table :headers="$table['headers']" :rows="[array_fill(0,count($table['headers']),'')]" :indices="['__INDEX__']" :prefix="'data[tables]['.$tableKey.'][rows]'" :label="$table['title']" :table-key="$tableKey" editable /></template>@endif
</section>
