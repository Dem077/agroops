<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Console\Command;

class PrepareDepartmentChat extends Command
{
    protected $signature = 'warehouse:department-chat';

    protected $description = 'Prepare the shared Sales, Marketing, Operations and Productions group without sending messages';

    public function handle(): int
    {
        $admin = User::where('role', 'admin')->where('active', true)->whereNotNull('approved_at')->orderBy('id')->first();
        if (! $admin) {
            $this->warn('Approve an admin account before preparing the department group.');

            return self::FAILURE;
        }
        $group = Conversation::firstOrCreate(['system_key' => Conversation::DEPARTMENT_GROUP], ['type' => 'group', 'name' => 'Sales, Marketing, Operations & Productions', 'created_by' => $admin->id]);
        if ($group->name !== 'Sales, Marketing, Operations & Productions') {
            $group->update(['name' => 'Sales, Marketing, Operations & Productions']);
        }
        $group->syncDepartmentParticipants();
        $this->info('Shared department group ready. No messages sent.');

        return self::SUCCESS;
    }
}
