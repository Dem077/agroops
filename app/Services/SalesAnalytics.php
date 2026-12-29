<?php

namespace App\Services;

use App\Models\DepartmentBoard;
use App\Support\BoardSchema;
use Carbon\CarbonImmutable;

class SalesAnalytics
{
    public function forDate(string $entryDate, bool $previousDayEntries = false, string $scope = 'main'): array
    {
        $offset = $previousDayEntries ? 1 : 0;
        $asOf = CarbonImmutable::parse($entryDate)->subDays($offset);
        $currentMonth = $asOf->startOfMonth();
        $previousMonth = $currentMonth->subMonth();
        $length = max($currentMonth->daysInMonth, $previousMonth->daysInMonth);
        $current = array_fill(0, $length, null);
        $previous = array_fill(0, $length, null);
        $amounts = [];
        $invalid = 0;
        $records = DepartmentBoard::where('department', 'sales')->whereBetween('date', [$previousMonth->addDays($offset)->format('Y-m-d'), $entryDate])->orderBy('date')->get(['date', 'data']);
        foreach ($records as $record) {
            $date = CarbonImmutable::parse($record->date->format('Y-m-d'))->subDays($offset);
            $raw = $record->data['metrics'][0] ?? '';
            if ($scope !== 'main') {
                $total = 0;
                $hasSales = false;
                foreach ($record->data['tables']['centreSales']['rows'] ?? [] as $row) {
                    if (! in_array($row[0] ?? '', BoardSchema::CENTRES, true) || ($scope !== 'all-centres' && ($row[0] ?? '') !== $scope) || ! in_array($row[1] ?? '', BoardSchema::CROPS, true)) {
                        continue;
                    }
                    if (! is_numeric($row[3] ?? '') || ! is_numeric($row[4] ?? '') || (float) $row[3] < 0 || (float) $row[4] < 0) {
                        continue;
                    }
                    $hasSales = true;
                    $total += (int) round((float) $row[3] * (float) $row[4] * 100);
                }
                $raw = $hasSales ? number_format($total / 100, 2, '.', '') : '';
            }
            $cents = $this->cents($raw);
            if ($cents === null) {
                if (trim((string) $raw) !== '') {
                    $invalid++;
                }

                continue;
            }
            $amounts[$date->format('Y-m-d')] = $cents;
            if ($date->format('Y-m') === $asOf->format('Y-m')) {
                $current[$date->day - 1] = $cents;
            } else {
                $previous[$date->day - 1] = $cents;
            }
        }
        $previousThrough = min($asOf->day, $previousMonth->daysInMonth);
        $previousComparable = array_slice($previous, 0, $previousThrough);
        $latestDate = array_key_last($amounts);
        $dayBefore = $latestDate ? CarbonImmutable::parse($latestDate)->subDay()->format('Y-m-d') : null;
        $latest = $latestDate ? $amounts[$latestDate] : null;
        $priorDay = $dayBefore ? ($amounts[$dayBefore] ?? null) : null;
        $currentTotal = array_sum(array_filter($current, fn ($value) => $value !== null));
        $previousTotal = array_sum(array_filter($previousComparable, fn ($value) => $value !== null));

        return [
            'scope' => $scope,
            'basis' => $previousDayEntries ? 'previous' : 'board',
            'entryDate' => $entryDate, 'asOf' => $asOf->format('Y-m-d'),
            'currentLabel' => $currentMonth->format('F Y'), 'previousLabel' => $previousMonth->format('F Y'),
            'currentMonth' => $currentMonth->format('Y-m'), 'previousMonth' => $previousMonth->format('Y-m'),
            'currentPeriod' => $currentMonth->format('d M').'–'.$asOf->format('d M Y'),
            'previousPeriod' => $previousMonth->format('d M').'–'.$previousMonth->day($previousThrough)->format('d M Y'),
            'current' => $current, 'previous' => $previous,
            'currentTotal' => $currentTotal, 'previousComparableTotal' => $previousTotal,
            'previousFullTotal' => array_sum(array_filter($previous, fn ($value) => $value !== null)),
            'currentRecordedDays' => count(array_filter($current, fn ($value) => $value !== null)),
            'previousRecordedDays' => count(array_filter($previousComparable, fn ($value) => $value !== null)),
            'monthlyChange' => $this->change($currentTotal, $previousTotal),
            'latestDate' => $latestDate, 'latestValue' => $latest,
            'priorDayDate' => $dayBefore, 'priorDayValue' => $priorDay, 'dailyChange' => $this->change($latest, $priorDay),
            'invalidEntries' => $invalid,
        ];
    }

    private function change(?int $current, ?int $previous): ?float
    {
        if ($current === null || $previous === null || $previous === 0) {
            return $current === 0 && $previous === 0 ? 0.0 : null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }

    private function cents(mixed $raw): ?int
    {
        if (! is_scalar($raw)) {
            return null;
        }
        $value = trim((string) $raw);
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/D', $value)) {
            $value = str_replace(',', '', $value);
        }
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/D', $value, $matches)) {
            if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0 || (float) $value >= 1_000_000_000_000) {
                return null;
            }
            $value = sprintf('%.3F', (float) $value);
            preg_match('/^(\d+)(?:\.(\d+))?$/D', $value, $matches);
        }
        if (strlen(ltrim($matches[1], '0')) > 12) {
            return null;
        }
        $fraction = str_pad($matches[2] ?? '', 3, '0');

        return (int) $matches[1] * 100 + (int) substr($fraction, 0, 2) + ((int) $fraction[2] >= 5 ? 1 : 0);
    }
}
