<?php

namespace App\Services;

use App\Models\DepartmentBoard;
use App\Models\StaffMember;
use Carbon\CarbonImmutable;

class AdminStatistics
{
    public function attendance(string $month): array
    {
        $date = CarbonImmutable::createFromFormat('!Y-m', $month);
        $summary = [];
        $empty = array_fill_keys(['P', 'A', 'L', 'S', 'O'], 0);
        foreach (StaffMember::orderBy('name')->get() as $member) {
            $summary[$member->department.'|'.$member->normalized_name] = ['name' => $member->name, 'staff_number' => $member->staff_number, 'department' => $member->department, 'counts' => $empty];
        }
        $invalid = 0;
        foreach (DepartmentBoard::whereBetween('date', [$date->format('Y-m-d'), $date->endOfMonth()->format('Y-m-d')])->get(['department', 'date', 'data']) as $board) {
            $daily = [];
            foreach ($board->data['roster']['rows'] ?? [] as $row) {
                $name = trim($row[0] ?? '');
                if ($name === '' || trim($row[1] ?? '') === '') {
                    continue;
                }
                $key = $board->department.'|'.mb_strtolower($name);
                $summary[$key] ??= ['name' => $name, 'staff_number' => null, 'department' => $board->department, 'counts' => $empty];
                $daily[$key][] = $row[1];
            }
            foreach ($daily as $key => $statuses) {
                $statuses = array_unique($statuses);
                if (count($statuses) !== 1 || ! array_key_exists(reset($statuses), $empty)) {
                    $invalid++;

                    continue;
                }
                $summary[$key]['counts'][reset($statuses)]++;
            }
        }

        return ['rows' => collect($summary)->sortBy('name')->values(), 'invalid' => $invalid];
    }

    public function monthlySales(int $year, string $scope, SalesAnalytics $analytics): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $date = CarbonImmutable::create($year, $month, 1)->endOfMonth();
            $data = $analytics->forDate($date->format('Y-m-d'), false, $scope);
            $months[] = ['label' => $date->format('F'), 'month' => $date->format('Y-m'), 'total' => $data['currentTotal'], 'recorded_days' => $data['currentRecordedDays'], 'invalid' => $data['invalidEntries'], 'days' => $date->daysInMonth];
        }
        $recorded = collect($months)->where('recorded_days', '>', 0);

        return ['months' => $months, 'highest' => $recorded->where('total', $recorded->max('total'))->values(), 'lowest' => $recorded->where('total', $recorded->min('total'))->values()];
    }
}
