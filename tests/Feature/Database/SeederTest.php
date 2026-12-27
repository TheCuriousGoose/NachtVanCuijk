<?php

namespace Tests\Feature\Database;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\HotLap;
use App\Models\Signup;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_demo_data_without_a_user(): void
    {
        $this->seed();

        $event = Event::current();
        $this->assertNotNull($event);
        $this->assertTrue($event->starts_at->isFuture());
        $this->assertGreaterThan(0, $event->signups()->count());
        $this->assertGreaterThan(0, Classroom::count());
        $this->assertGreaterThan(0, Signup::has('competitionGames')->count());
        $this->assertGreaterThan(0, $event->hotLaps()->count());
        // The history of the event is not something to make up.
        $this->assertSame(0, TimelineItem::count());
        $this->assertSame(0, User::count());

        foreach (Sponsor::all() as $sponsor) {
            $this->assertFileExists(public_path($sponsor->logo_path));
        }

        foreach (CompetitionGame::all() as $game) {
            $this->assertFileExists(public_path($game->image_path));
        }

        $this->assertSame(6, Sponsor::count());
        $this->assertSame(4, CompetitionGame::count());
        $this->assertSame(4, $event->competitionGames()->count());
    }

    public function test_it_creates_one_active_and_one_older_edition(): void
    {
        $this->seed();

        $this->assertSame(2, Event::count());
        $this->assertSame(1, Event::where('is_active', true)->count());
        $previous = Event::where('is_active', false)->sole();
        $this->assertTrue($previous->starts_at->lessThan(Event::current()->starts_at));
        $this->assertGreaterThan(0, $previous->signups()->count());
        $this->assertGreaterThan(0, $previous->hotLaps()->count());

        // Nobody is entered for a game their edition does not offer.
        foreach (Signup::with('competitionGames', 'event.competitionGames')->get() as $signup) {
            $this->assertEmpty(array_diff(
                $signup->competitionGames->modelKeys(),
                $signup->event->competitionGames->modelKeys(),
            ));
        }
    }

    public function test_it_can_run_twice(): void
    {
        $this->seed();
        $counts = [Event::count(), Classroom::count(), Sponsor::count(), CompetitionGame::count(), Signup::count(), HotLap::count()];

        $this->seed();

        $this->assertSame($counts, [Event::count(), Classroom::count(), Sponsor::count(), CompetitionGame::count(), Signup::count(), HotLap::count()]);
    }
}
