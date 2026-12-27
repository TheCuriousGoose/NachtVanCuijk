<?php

namespace App\Services\Mail;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/** Proof that the server runs the scheduler. Without it no mailing is sent. */
class SchedulerHeartbeat
{
    private const KEY = 'mail.scheduler.heartbeat';

    /** Called every minute by the scheduler. */
    public static function record(): void
    {
        Cache::forever(self::KEY, now()->getTimestamp());
    }

    public static function lastRun(): ?CarbonInterface
    {
        $timestamp = Cache::get(self::KEY);

        return $timestamp === null ? null : Date::createFromTimestamp($timestamp, config('app.timezone'));
    }

    /** Whether the scheduler ran in the last five minutes. */
    public static function ranRecently(): bool
    {
        return self::lastRun()?->greaterThanOrEqualTo(now()->subMinutes(5)) ?? false;
    }
}
