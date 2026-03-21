<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run')->everyMinute();
Schedule::command('alerts:evaluate')->everyMinute();
Schedule::command('metrics:collect')->everyMinute();
Schedule::command('metrics:prune')->dailyAt('02:00');
Schedule::command('wan:monitor')->everyMinute();
Schedule::command('config:detect-drift')->everyFifteenMinutes();
Schedule::command('ipam:sync')->everyFifteenMinutes();
Schedule::command('reboots:execute')->everyMinute();
Schedule::command('logs:collect')->everyTwoMinutes();
Schedule::command('logs:prune-aggregated')->dailyAt('03:00');
Schedule::command('config:git-backup')->hourly()->when(function () {
    return \App\Models\GitBackupSetting::where('auto_backup', true)->exists();
});
