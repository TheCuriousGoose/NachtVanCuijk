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

// The server only has to run `schedule:run` every minute (see docs/mail.md).

// First, so that the panel can tell whether the scheduler runs at all.
Schedule::call(fn () => SchedulerHeartbeat::record())
    ->name('mail-scheduler-heartbeat')
    ->everyMinute();

// Sends the mailings. The lock expires after five minutes, not after the default of a day,
// so a killed worker does not stop the mail until tomorrow.
Schedule::command('queue:work database --queue=mailings --stop-when-empty --max-time=55')
    ->everyMinute()
    ->withoutOverlapping(5);
