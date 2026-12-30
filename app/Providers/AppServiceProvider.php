<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\DepartmentBoardPolicy;
use App\Support\BoardSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        require base_path('routes/channels.php');
        if (app()->environment('production') && str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        Gate::define('edit-department', [DepartmentBoardPolicy::class, 'edit']);
        Gate::define('edit-schedule', [DepartmentBoardPolicy::class, 'schedule']);
        Gate::define('manage-staff', fn (User $user, string $department) => array_key_exists($department, BoardSchema::departments()) && ($user->role === 'admin' || ($user->role === 'hod' && $user->department === $department)));
        Gate::define('view-staff-contacts', fn (User $user) => $user->isLeadership());
        Gate::define('comment-department', fn (User $user) => $user->isLeadership());
        Gate::define('edit-metadata', [DepartmentBoardPolicy::class, 'metadata']);
    }
}
