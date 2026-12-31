<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateWarehouseAccounts extends Command
{
    protected $signature = 'warehouse:accounts';

    protected $description = 'Create missing shared accounts using private environment passwords; never reset an existing account';

    public function handle(): int
    {
        $accounts = ['admin' => 'Administrator', ...BoardSchema::DEPARTMENTS];
        foreach ($accounts as $username => $name) {
            if (! User::where('username', $username)->exists() && strlen(config("warehouse.passwords.$username") ?? '') < 8) {
                $this->error(strtoupper($username).'_PASSWORD must contain at least 8 characters in the private environment.');

                return self::FAILURE;
            }
        }
        DB::transaction(function () use ($accounts) {
            foreach ($accounts as $username => $name) {
                $existing = User::where('username', $username)->first();
                if ($existing) {
                    if ($existing->role !== ($username === 'admin' ? 'admin' : 'hod') || ($username !== 'admin' && $existing->department !== $username)) {
                        throw new \RuntimeException("Unexpected role on $username; review the account manually.");
                    }
                    $this->line("Already exists: $username");

                    continue;
                }
                User::create(['username' => $username, 'name' => $name, 'role' => $username === 'admin' ? 'admin' : 'hod', 'department' => $username === 'admin' ? null : $username, 'email' => "$username@warehouse.local", 'approved_at' => now(), 'active' => true, 'password' => config("warehouse.passwords.$username"), 'must_change_password' => true]);
                $this->info("Created: $username");
            }
        });

        return self::SUCCESS;
    }
}
