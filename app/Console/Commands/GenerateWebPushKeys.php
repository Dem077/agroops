<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateWebPushKeys extends Command
{
    protected $signature = 'warehouse:push-keys';

    protected $description = 'Generate VAPID keys to save privately in the server environment';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $this->line('WEBPUSH_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('WEBPUSH_PRIVATE_KEY='.$keys['privateKey']);
        $this->info('Save these keys in the private deployment environment. Keep the same keys across deployments.');

        return self::SUCCESS;
    }
}
