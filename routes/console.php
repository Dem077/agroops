<?php

use App\Services\CallLifecycle;
use Illuminate\Support\Facades\Schedule;

Schedule::command('warehouse:archive')->dailyAt('00:05')->timezone(config('app.timezone'))->withoutOverlapping();
Schedule::call(fn () => app(CallLifecycle::class)->expire())->name('expire-calls')->everyTenSeconds()->withoutOverlapping();
