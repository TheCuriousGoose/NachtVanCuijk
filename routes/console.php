<?php

use App\Services\Mail\SchedulerHeartbeat;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The queue worker of `artisan dev` does not send mailings, the scheduler does.
DevCommands::artisan('schedule:work', 'scheduler');

Schedule::call(fn () => SchedulerHeartbeat::record())
    ->name('mail-scheduler-heartbeat')
    ->everyMinute();

// The lock expires after 5 minutes, not a day, so a killed worker does not stop the mail.
Schedule::command('queue:work database --queue=mailings --stop-when-empty --max-time=55')
    ->everyMinute()
    ->withoutOverlapping(5);
