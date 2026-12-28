<?php

namespace App\Console\Commands;

use App\Models\DepartmentBoard;
use Illuminate\Console\Command;

class ArchiveBoards extends Command
{
    protected $signature = 'warehouse:archive {--days= : Override the configured retention window} {--dry-run}';

    protected $description = 'Mark older daily boards archived, retaining all data and staff lists';

    public function handle(): int
    {
        $days = $this->option('days') ?? config('warehouse.archive_after_days');
        if (! is_numeric($days) || (int) $days < 0 || (string) (int) $days !== (string) $days) {
            $this->error('Days must be a non-negative integer.');

            return self::FAILURE;
        }
        if ((int) $days === 0) {
            $this->info('Automatic archiving is disabled.');

            return self::SUCCESS;
        }
        $cutoff = today()->subDays((int) $days)->format('Y-m-d');
        $query = DepartmentBoard::where('date', '<', $cutoff)->whereNull('archived_at');
        $count = $query->count();
        if (! $this->option('dry-run')) {
            $query->update(['archived_at' => now()]);
        }
        $this->info(($this->option('dry-run') ? 'Would archive ' : 'Archived ').$count.' department boards before '.$cutoff.'. No data or staff were deleted.');

        return self::SUCCESS;
    }
}
