<?php

namespace App\Console\Commands;

use App\Models\StaffMember;
use App\Models\User;
use App\Services\StaffSpreadsheet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportStaffAccounts extends Command
{
    protected $signature = 'warehouse:import-staff {file : Private XLSX staff contact list} {--dry-run : Validate without creating accounts}';

    protected $description = 'Create staff-number logins, profiles and contact records from the company spreadsheet; existing passwords are never reset';

    public function handle(StaffSpreadsheet $reader): int
    {
        $rows = $reader->read($this->argument('file'));
        if (mb_strtolower(trim($rows[0][1] ?? '')) !== 'staff no') {
            $this->error('Expected Staff No in column B and names in column C.');

            return self::FAILURE;
        }
        $records = [];
        $seen = [];
        foreach (array_slice($rows, 1) as $index => $row) {
            if (trim($row[1]) === '' && trim($row[2]) === '') {
                continue;
            }
            $number = trim($row[1]);
            if (! ctype_digit($number) || (int) $number <= 0) {
                $this->error('Invalid staff number on spreadsheet row '.($index + 2));

                return self::FAILURE;
            }
            $number = str_pad((string) (int) $number, 4, '0', STR_PAD_LEFT);
            if (isset($seen[$number])) {
                $this->error("Duplicate staff number $number.");

                return self::FAILURE;
            }
            $seen[$number] = true;
            $department = $this->department($row[3]);
            if (! $department) {
                $this->error('Unmapped department on row '.($index + 2).'. Update the department mapping before importing.');

                return self::FAILURE;
            }
            $phone = implode(' / ', array_map(function ($number) {
                $number = trim($number);

                return preg_match('/^960\d{7}$/', $number) ? '+'.$number : $number;
            }, preg_split('/[\/,;]/', preg_replace('/\.0$/', '', trim($row[5])))));
            $record = ['staff_number' => $number, 'name' => trim($row[2]), 'department' => $department, 'designation' => trim($row[4]), 'phone' => $phone, 'work_location' => trim($row[6])];
            $validation = Validator::make($record, ['staff_number' => 'required|string|max:20', 'name' => 'required|string|max:200', 'department' => 'required|string', 'designation' => 'nullable|string|max:120', 'phone' => ['nullable', 'string', 'max:50', 'regex:/^[+0-9() .\/,;-]+$/'], 'work_location' => 'nullable|string|max:150']);
            if ($validation->fails()) {
                $this->error('Invalid record on row '.($index + 2).': '.$validation->errors()->first());

                return self::FAILURE;
            }
            $existing = User::where('username', $number)->first();
            if ($existing && $existing->staff_number !== $number) {
                $this->error("Username $number already belongs to a different account. No data changed.");

                return self::FAILURE;
            }
            $member = StaffMember::where('department', $department)->where('normalized_name', mb_strtolower($record['name']))->first();
            if ($member && $member->staff_number && $member->staff_number !== $number) {
                $this->error("Staff name/number collision for $number. No data changed.");

                return self::FAILURE;
            }
            $records[] = $record;
        }
        $this->info('Validated '.count($records).' staff records across '.count(array_unique(array_column($records, 'department'))).' departments.');
        if ($this->option('dry-run')) {
            $this->info('Dry run only. No accounts or contacts changed.');

            return self::SUCCESS;
        }
        $password = config('warehouse.staff_initial_password');
        if (strlen($password ?? '') < 8) {
            $this->error('Set STAFF_INITIAL_PASSWORD privately in the environment first.');

            return self::FAILURE;
        }
        $created = 0;
        $skipped = 0;
        DB::transaction(function () use ($records, $password, &$created, &$skipped) {
            foreach ($records as $record) {
                if (User::where('username', $record['staff_number'])->exists()) {
                    $skipped++;

                    continue;
                }
                $user = User::create(['username' => $record['staff_number'], 'staff_number' => $record['staff_number'], 'name' => $record['name'], 'email' => 'staff'.$record['staff_number'].'@warehouse.local', 'password' => $password, 'must_change_password' => true, 'role' => 'staff', 'department' => $record['department'], 'phone' => $record['phone'], 'designation' => $record['designation'], 'approved_at' => now(), 'active' => true]);
                $member = StaffMember::where('staff_number', $record['staff_number'])->first() ?? StaffMember::where('department', $record['department'])->where('normalized_name', mb_strtolower($record['name']))->first() ?? new StaffMember;
                $member->fill([...$record, 'normalized_name' => mb_strtolower($record['name']), 'user_id' => $user->id, 'active' => true, 'on_daily_board' => mb_strtolower($record['work_location']) === 'warehouse', 'position' => (int) $record['staff_number']])->save();
                $created++;
            }
        });
        $this->info("Created $created staff accounts and contact records; skipped $skipped existing accounts without changing passwords.");
        $this->info('Staff numbers are the usernames. All imported accounts are Staff; Admin can assign HOD or Admin access.');

        return self::SUCCESS;
    }

    private function department(string $value): ?string
    {
        $value = mb_strtolower(preg_replace('/\s+/', ' ', trim($value)));

        return match ($value) {
            'production' => 'production','operations','operations department' => 'operations','sales','sales & marketing' => 'sales',
            'business development','business development department' => 'business-development','human resources','human resources department' => 'human-resources',
            'finance & accounts','finance & accounts department' => 'finance','administration' => 'administration','project','projects' => 'projects',
            'md bureau' => 'md-bureau','corporate affairs' => 'corporate-affairs','procurement','procurement department' => 'procurement',default => null,
        };
    }
}
