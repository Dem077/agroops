@props(['headers', 'rows', 'prefix', 'label', 'tableKey' => '', 'editable' => false, 'staff' => [], 'indices' => null, 'forecast' => false, 'form' => null, 'removable' => false, 'remarkAccounts' => [], 'emptyMessage' => 'No entries recorded.'])
@php $staffRemarks = $editable && $tableKey === 'roster' && count($remarkAccounts); $recordTable = in_array($tableKey, ['centreInventory','centreSales','islandRequests','coordinatorLog','islandPrices']); @endphp
<div class="table-scroll {{ $tableKey === 'roster' ? 'roster-table' : '' }}" @if($staffRemarks) data-staff-remark-accounts="{{ json_encode($remarkAccounts, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) }}" @endif>
<table class="mobile-cards" aria-label="{{ $label }}">
    <thead><tr>@foreach($headers as $column=>$header)@if(!$forecast || $column !== 4)<th scope="col">{{ $header }}</th>@endif @endforeach @if(($forecast || $removable) && $editable)<th class="row-action-heading">Remove</th>@endif @if($recordTable && $editable)<th class="record-action-heading">Action</th>@endif @if($staffRemarks)<th>Remark</th>@endif</tr></thead>
    <tbody>
    @php
        $visibleRows = $editable ? $rows : array_filter($rows, fn($row) => count(array_filter($tableKey === 'handover' ? array_slice($row, 1) : $row, fn($value) => trim((string)$value) !== '')) > 0);
    @endphp
    @forelse($visibleRows as $localIndex => $row)
        @php
            $rowIndex = $indices[$localIndex] ?? $localIndex;
        @endphp
        <tr @if($forecast) data-forecast-row data-row-key="{{ $rowIndex }}" @endif>
        @foreach($headers as $column => $header)
            @php
                $value = (string)($row[$column] ?? '');
                $control = \App\Support\BoardSchema::control($header, $tableKey);
                if ($header === 'Staff name' && count($staff)) $control = ['type' => 'select', 'options' => array_combine($staff, $staff)];
                $type = $control['type'];
                if ($value !== '' && (($type === 'number' && !is_numeric($value)) || ($type === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) || ($type === 'time' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value)) || ($type === 'datetime-local' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value)))) $type = 'text';
                $fieldName = $prefix.'['.$rowIndex.']['.$column.']';
                $fieldLabel = $label.', row '.(is_numeric($rowIndex) ? $rowIndex + 1 : 1).', '.$header;
            @endphp
            @if($forecast && $column === 4)
                <td class="legacy-arrival-field"><input type="hidden" name="{{ $fieldName }}" value="{{ $value }}" data-col="4"></td>
            @else
            <td data-label="{{ $header }}">
                @if(!$editable)
                    <span class="readonly-cell {{ $recordTable && $header === 'Status' && $value !== '' ? 'request-status' : '' }} {{ $value === '' ? 'cell-empty' : '' }} {{ $header === 'Att.' && $value !== '' ? 'attendance-value attendance-'.$value : '' }}" title="{{ $header === 'Att.' ? ['P'=>'Present','L'=>'Leave','S'=>'Sick','O'=>'Off','A'=>'Absent'][$value] ?? 'Not recorded' : $value }}">{{ $value !== '' ? $value : '—' }}</span>
                @elseif($type === 'select')
                    @if($header === 'Department')
                        <input @if($form) form="{{ $form }}" @endif name="{{ $fieldName }}" value="{{ $value }}" readonly aria-label="{{ $fieldLabel }}" data-col="{{ $column }}">
                    @else
                        <select @if($form) form="{{ $form }}" @endif name="{{ $fieldName }}" aria-label="{{ $fieldLabel }}" title="{{ $header === 'Att.' ? ['P'=>'Present','L'=>'Leave','S'=>'Sick','O'=>'Off','A'=>'Absent'][$value] ?? 'Attendance' : $value }}" data-col="{{ $column }}" @disabled(!$editable)>
                            <option value="">{{ $header === 'Att.' ? '—' : 'Select…' }}</option>
                            @if($value !== '' && !array_key_exists($value, $control['options']))<option selected value="{{ $value }}">{{ $value }}</option>@endif
                            @foreach($control['options'] as $option => $text)<option value="{{ $option }}" @selected($value === (string)$option)>{{ $text }}</option>@endforeach
                        </select>
                    @endif
                @elseif($type === 'textarea')
                    <textarea name="{{ $fieldName }}" aria-label="{{ $fieldLabel }}" data-col="{{ $column }}" rows="3" @readonly(!$editable)>{{ $value }}</textarea>
                @else
                    <input @if($form) form="{{ $form }}" @endif type="{{ $type }}" name="{{ $fieldName }}" value="{{ $value }}" aria-label="{{ $fieldLabel }}" title="{{ $value ?: $header }}" data-col="{{ $column }}" @readonly(!$editable || \App\Support\BoardSchema::computedColumn($tableKey) === $column)
                        @if($type === 'number') step="any" inputmode="decimal" @if($control['min'] !== null) min="{{ $control['min'] }}" @endif @endif
                        @if($type === 'text') placeholder="{{ str_contains($header, 'name') || in_array($header, ['Owner','Assigned to','Confirmed by','Approved by','Responsible person']) ? 'Enter name' : 'Enter details' }}" @endif>
                @endif
            </td>
            @endif
        @endforeach
        @if($forecast && $editable)<td class="row-action" data-label="Remove"><button type="button" data-remove-arrival aria-label="Remove harvest">×</button></td>@endif
        @if($removable && $editable)<td class="row-action" data-label="Remove"><button type="button" data-remove-sales-row aria-label="Remove {{ ['orders'=>'order','contacts'=>'follow-up','work'=>'task'][$tableKey] ?? 'entry' }}">×</button></td>@endif
        @if($editable && in_array($tableKey, ['centreInventory','centreSales','islandRequests','coordinatorLog','islandPrices']))<td class="record-row-actions" data-label=""><button type="button" data-remove-record aria-label="Remove record">Remove</button></td>@endif
        @if($staffRemarks)
            @php $remarkId = $remarkAccounts[mb_strtolower(trim($row[0] ?? ''))] ?? ''; @endphp
            <td class="staff-remark-cell" data-label="Remark"><button type="button" class="staff-remark-button" data-staff-remark="{{ $remarkId }}" @disabled(!$remarkId) aria-label="Send remark to {{ $row[0] ?: 'selected staff' }}">Remark</button></td>
        @endif
        </tr>
    @empty
        @php
            $placeholderHeaders = array_filter($headers, fn($column) => !$forecast || $column !== 4, ARRAY_FILTER_USE_KEY);
            if (($forecast || $removable) && $editable) $placeholderHeaders[] = 'Remove';
            if ($recordTable && $editable) $placeholderHeaders[] = 'Action';
            if ($staffRemarks) $placeholderHeaders[] = 'Remark';
        @endphp
        @for($placeholder = 0; $placeholder < 3; $placeholder++)
            <tr class="table-empty-row table-placeholder-row" aria-label="{{ $emptyMessage }}">
                @foreach($placeholderHeaders as $header)<td data-label="{{ $header }}"><span class="readonly-cell cell-empty" aria-label="Not entered">—</span></td>@endforeach
            </tr>
        @endfor
    @endforelse
    </tbody>
</table>
</div>
