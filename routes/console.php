<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('warehouse:archive')->dailyAt('00:05')->timezone(config('app.timezone'))->withoutOverlapping();
