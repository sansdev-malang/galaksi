<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('galaksi:release-expired-holds')->everyMinute()->withoutOverlapping();
Schedule::command('galaksi:auto-complete-orders')->everyFiveMinutes()->withoutOverlapping();
