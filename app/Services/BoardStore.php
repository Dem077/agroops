<?php

namespace App\Services;

use App\Models\BoardMetadata;
use App\Models\DepartmentBoard;
use App\Models\StaffMember;
use App\Support\BoardSchema;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class BoardStore
{
    public function view(string $date): array
    {
        $sections = [];
        foreach (BoardSchema::DEPARTMENTS as $department => $title) {
            $record = DepartmentBoard::whereDate('date', $date)->where('department', $department)->first();
            $staff = StaffMember::where('department', $department)->where('active', true)->where('on_daily_board', true)->orderBy('position')->pluck('name')->all();
            $data = array_replace_recursive(BoardSchema::empty($department), $record?->data ?? []);
            // Preserve an existing snapshot's exact row count, including intentionally removed arrivals.
            if ($record) {
                $data = array_replace(BoardSchema::empty($department), $record->data);
                $data['tables'] = array_replace(BoardSchema::empty($department)['tables'], $record->data['tables'] ?? []);
            }
            if (! $record && $department === 'production') {
                $previous = DepartmentBoard::where('department', 'production')->whereDate('date', '<', $date)->latest('date')->first();
                if ($previous) {
                    $data['tables'] = array_replace($data['tables'], $previous->data['tables']);
                    $data['note'] = $previous->data['note'] ?? '';
                    $data['handoverRows'] = $previous->data['handoverRows'];
                }
            }
            if (! $record && $department === 'sales') {
                $previous = DepartmentBoard::where('department', 'sales')->whereDate('date', '<', $date)->latest('date')->first();
                if ($previous) {
                    $data['tables'] = array_replace($data['tables'], $previous->data['tables']);
                    $data['note'] = $previous->data['note'] ?? '';
                }
            }
            if (! $record && $department === 'operations') {
                $previous = DepartmentBoard::where('department', 'operations')->whereDate('date', '<', $date)->latest('date')->first();
                $data['note'] = $previous?->data['note'] ?? '';
                $data['tables']['work'] = $previous?->data['tables']['work'] ?? ['rows' => []];
                $previousData = $previous ? BoardSchema::calculateRecords($previous->data) : [];
                $data['tables']['centreInventory']['rows'] = array_map(fn ($row) => [$row[0], $row[1], $row[2], $row[8], '', '', '', '', $row[8]], $previousData['tables']['centreInventory']['rows'] ?? []);
            }
            if (! $record && $department === 'sales') {
                $data['tables']['centreSales'] = ['rows' => []];
            }
            $data = BoardSchema::calculateRecords($data);
            if (! $record || $date >= now()->format('Y-m-d')) {
                $excluded = StaffMember::where('department', $department)->where('on_daily_board', false)->pluck('normalized_name')->all();
                $data['roster']['rows'] = array_values(array_filter($data['roster']['rows'], fn ($row) => ! in_array(mb_strtolower(trim($row[0] ?? '')), $excluded, true)));
                $data = BoardSchema::withStaff($data, $staff);
            }
            $sections[$department] = compact('title', 'data', 'staff', 'record');
        }

        return ['sections' => $sections, 'metadata' => BoardMetadata::whereDate('date', $date)->first(), 'week' => BoardSchema::week($date)];
    }

    public function saveDepartment(string $date, string $department, array $data, int $version): array
    {
        $data['handoverRows'] = array_map(fn ($row) => [BoardSchema::DEPARTMENTS[$department], ...array_slice($row, 1)], $data['handoverRows']);

        return $this->write('department_boards', ['date' => $date, 'department' => $department], ['data' => json_encode($data, JSON_THROW_ON_ERROR), 'archived_at' => null], $version);
    }

    public function saveMetadata(string $date, array $data, int $version): array
    {
        return $this->write('board_metadata', ['date' => $date], ['site' => $data['site'] ?? '', 'duty_lead' => $data['duty_lead'] ?? ''], $version);
    }

    private function write(string $table, array $identity, array $values, int $version): array
    {
        $now = now();
        $values = [...$values, 'updated_at' => $now, 'version' => $version + 1];
        if ($version === 0) {
            $saved = DB::table($table)->insertOrIgnore([...$identity, ...$values, 'created_at' => $now]);
        } else {
            $saved = DB::table($table)->where($identity)->where('version', $version)->update($values);
        }
        if (! $saved) {
            throw new ConflictHttpException('This section changed in another browser. Your entries are still on screen. Copy them before refreshing to load the latest version.');
        }

        return ['version' => $version + 1, 'saved_at' => $now->toIso8601String()];
    }

    public function saveStaff(string $department, array $names): void
    {
        $names = collect($names)->map(fn ($name) => trim($name))->filter()->unique(fn ($name) => mb_strtolower($name))->values();
        DB::transaction(function () use ($department, $names) {
            StaffMember::where('department', $department)->update(['active' => false]);
            foreach ($names as $position => $name) {
                StaffMember::updateOrCreate(['department' => $department, 'normalized_name' => mb_strtolower($name)], ['name' => $name, 'active' => true, 'position' => $position]);
            }
        });
    }
}
