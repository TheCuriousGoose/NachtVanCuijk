<?php

namespace Tests\Feature\Mail;

use App\Models\Mailing;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    public function test_the_heartbeat_tells_whether_the_scheduler_runs(): void
    {
        $this->assertFalse(Mailing::schedulerRanRecently());
        $this->assertNull(Mailing::lastSchedulerRun());

        $this->scheduled('mail-scheduler-heartbeat')->run($this->app);

        $this->assertTrue(Mailing::schedulerRanRecently());
        $this->assertNotNull(Mailing::lastSchedulerRun());

        $this->travel(6)->minutes();

        $this->assertFalse(Mailing::schedulerRanRecently());
    }

    public function test_a_queue_worker_is_started_every_minute_without_overlapping(): void
    {
        $worker = $this->scheduled('queue:work database --queue=mailings --stop-when-empty --max-time=55');

        $this->assertSame('* * * * *', $worker->expression);
        $this->assertTrue($worker->withoutOverlapping);
        $this->assertSame(5, $worker->expiresAt);
    }

    private function scheduled(string $part): Event
    {
        $this->app->make(Kernel::class)->bootstrap();

        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains($event->command ?? $event->description, $part));

        $this->assertNotNull($event, "Nothing scheduled for {$part}.");

        return $event;
    }
}
