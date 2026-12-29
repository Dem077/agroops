<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class BoardSchema
{
    public const DEPARTMENTS = ['production' => 'Production', 'operations' => 'Operations', 'sales' => 'Sales'];

    public static function departments(): array
    {
        return config('warehouse.departments', self::DEPARTMENTS);
    }

    public static function rosterHeaders(): array
    {
        return ['Staff name', 'Att.', '08–09', '09–10', '10–11', '11–12', '12–13', '13–14', '14–15'];
    }

    public static function tables(string $department): array
    {
        return match ($department) {
            'production' => ['forecast' => ['title' => 'Seven-day harvest calendar', 'headers' => ['Island / farmer', 'Crop', 'Est. kg', 'Harvest date', 'Arrival date + time', 'Confirmed by'], 'count' => 0]],
            'operations' => [
                'work' => ['title' => 'Plan operations work', 'headers' => ['Task / activity', 'Category', 'Planned date + time', 'Assigned to', 'Status', 'Notes'], 'count' => 0],
                'inventory' => ['title' => 'Inventory update', 'headers' => ['Crop', 'Opening kg', 'Received kg', 'Dispatched kg', 'Disposed kg', 'Adjust ± kg', 'Closing kg'], 'count' => 4],
                'disposal' => ['title' => 'Daily crop disposal', 'headers' => ['Crop / lot ref.', 'kg', 'Reason', 'Approved by'], 'count' => 3],
                'cleaning' => ['title' => 'Warehouse cleaning duty', 'headers' => ['Area / task', 'Assigned to', 'Due time', 'Done / time'], 'count' => 3],
                'logistics' => ['title' => 'Loading / unloading / logistics', 'headers' => ['Time', 'Task / job ref.', 'From → To', 'Lead / crew', 'Vessel / vehicle', 'Status'], 'count' => 5],
                'purchases' => ['title' => 'Purchase requests', 'headers' => ['PR no. / item', 'Qty', 'Needed by', 'Requested by', 'Status'], 'count' => 4],
                'payments' => ['title' => 'Farmer payment follow-up', 'headers' => ['Farmer / invoice ref.', 'Due date', 'Payment status', 'Finance confirmed by / ref.'], 'count' => 4],
            ],
            'sales' => [
                'orders' => ['title' => 'Orders & dispatches', 'headers' => ['Customer / order ref.', 'Crop / qty (kg)', 'Dispatch by', 'Owner', 'Status'], 'count' => 4],
                'contacts' => ['title' => 'Customer follow-ups', 'headers' => ['Customer', 'Contact time', 'Outcome', 'Next action / loss reason', 'Owner', 'Due'], 'count' => 5],
            ],
            default => [],
        };
    }

    public static function emptyRows(int $count, int $columns): array
    {
        return array_fill(0, $count, array_fill(0, $columns, ''));
    }

    public static function empty(string $department): array
    {
        $data = ['roster' => ['rows' => self::emptyRows(6, 9)], 'tables' => [], 'handoverRows' => self::emptyRows(2, 5)];
        foreach (self::tables($department) as $key => $table) {
            $data['tables'][$key] = ['rows' => self::emptyRows($table['count'], count($table['headers']))];
        }
        $data['note'] = '';
        if ($department === 'operations') {
            $data['countedAt'] = '';
        }
        if ($department === 'sales') {
            $data['metrics'] = array_fill(0, 6, '');
        }
        foreach ($data['handoverRows'] as &$row) {
            $row[0] = self::DEPARTMENTS[$department];
        }

        return $data;
    }

    public static function withStaff(array $data, array $names): array
    {
        $rows = $data['roster']['rows'];
        foreach ($names as $name) {
            if (collect($rows)->contains(fn ($row) => mb_strtolower(trim($row[0] ?? '')) === mb_strtolower($name))) {
                continue;
            }
            $blank = collect($rows)->search(fn ($row) => collect($row)->every(fn ($cell) => trim($cell ?? '') === ''));
            $row = [$name, ...array_fill(0, 8, '')];
            if ($blank === false) {
                $rows[] = $row;
            } else {
                $rows[$blank] = $row;
            }
        }
        $data['roster']['rows'] = $rows;

        return $data;
    }

    public static function week(string $date): array
    {
        return array_map(fn ($index) => CarbonImmutable::parse($date)->addDays($index)->format('Y-m-d'), range(0, 6));
    }

    public static function scheduledDate(array $row): string
    {
        return substr($row[3] ?? '', 0, 10);
    }

    public static function control(string $header, string $table): array
    {
        $options = match ($header) {
            'Category' => ['Inventory', 'Disposal', 'Cleaning', 'Logistics', 'Purchasing', 'Payments', 'Other'],
            'Att.' => ['P' => 'P', 'L' => 'L', 'S' => 'S', 'O' => 'O', 'A' => 'A'],
            'Department' => self::DEPARTMENTS,
            'Payment status' => ['Pending', 'Part paid', 'Paid'],
            'Outcome' => ['Ordered', 'Follow-up', 'No answer', 'Lost'],
            'Status' => $table === 'purchases' ? ['Requested', 'Approved', 'Ordered', 'Received'] : ['To do', 'Doing', 'Done', 'Hold'],
            default => null,
        };
        if ($options !== null) {
            if (array_is_list($options)) {
                $options = array_combine($options, $options);
            }
            if ($header === 'Department') {
                $options = array_combine(array_values($options), array_values($options));
            }

            return ['type' => 'select', 'options' => $options];
        }
        $type = match (true) {
            ($table === 'orders' && $header === 'Dispatch by') || ($table === 'contacts' && $header === 'Due') => 'datetime-local',
            in_array($header, ['Harvest date', 'Due date']) => 'date',
            in_array($header, ['Arrival date + time', 'Planned date + time']) => 'datetime-local',
            in_array($header, ['Time', 'Due time', 'Contact time']) => 'time',
            $header === 'Qty' || $header === 'kg' || preg_match('/\bkg$/', $header) => 'number',
            default => 'text',
        };

        return ['type' => $type, 'min' => $header === 'Adjust ± kg' ? null : 0];
    }
}
