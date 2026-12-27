<?php

namespace Tests\Feature\Legacy;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\Signup;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * For tests that run the real migrations against tables of the old site. They start and end with
 * an empty database, without transactions, because DDL and test transactions do not mix well.
 */
trait MigratesOldDatabase
{
    use BuildsOldDatabase;

    /** Called by Laravel after the database guard in Tests\TestCase. */
    protected function setUpMigratesOldDatabase(): void
    {
        RefreshDatabaseState::$migrated = false;
        Schema::dropAllTables();

        $this->beforeApplicationDestroyed(fn () => Schema::dropAllTables());
    }

    protected function runMigrations(): void
    {
        $this->artisan('migrate')->assertSuccessful()->run();
    }

    protected function rollBackMigrations(): void
    {
        $this->artisan('migrate:rollback')->assertSuccessful()->run();
    }

    /** Checks the result of importing BuildsOldDatabase::seedOldData(). */
    protected function assertSeededDataWasImported(string $oldHash): void
    {
        $event = Event::sole();
        $this->assertSame('Nacht van Cuijk', $event->name);
        $this->assertSame('2023-12-21 17:00:00', $event->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('7.50', $event->snack_car_price);
        // The end time, the location and the pages are added after the import.
        $this->assertSame('2023-12-22 07:00:00', $event->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('Koning Willem 1 College', $event->location_name);
        $this->assertSame(
            ['about' => 6, 'competitions' => 1, 'confirmation' => 1, 'contact' => 2, 'home' => 10, 'make-a-wish' => 1, 'signup' => 1, 'terms' => 1],
            $event->blocks()->get()->countBy(fn (EventBlock $block) => $block->page->value)->sortKeys()->all(),
        );
        $this->assertTrue($event->is_active);
        // That night has been: the site must not take signups for it again.
        $this->assertFalse($event->signups_open);

        $this->assertSame(5, $event->signups()->count());
        // The old site never asked for consent to send mail.
        $this->assertSame(0, Signup::where('wants_updates', true)->count());
        $this->assertSame(2, Signup::where('email', 'jan@example.com')->count());
        $this->assertEquals(
            ['A1.01' => 20, 'B2.05' => 2, 'Z9' => 0],
            Classroom::pluck('capacity', 'number')->all(),
        );
        $this->assertSame(2, Classroom::where('number', 'A1.01')->sole()->signups()->count());

        $this->assertSame(['Ubisoft', 'Unicenter'], Sponsor::orderBy('name')->pluck('name')->all());
        $this->assertNull(Sponsor::where('name', 'Unicenter')->sole()->website_url);
        $this->assertSame('images/sponsors/ubisoft.jpg', Sponsor::where('name', 'Ubisoft')->sole()->logo_path);

        $this->assertSame(2, CompetitionGame::count());
        $this->assertEqualsCanonicalizing(CompetitionGame::pluck('id')->all(), $event->competitionGames->modelKeys());
        $jan = Signup::where('email', 'jan@example.com')->orderBy('id')->first();
        $this->assertSame(['CS GO', 'Valorant'], $jan->competitionGames()->orderBy('title')->pluck('title')->all());
        $this->assertSame(3, CompetitionGame::withCount('signups')->get()->sum('signups_count'));

        $this->assertFalse(Schema::hasTable('hot_laps'));

        $user = User::sole();
        $this->assertSame('beheer', $user->username);
        $this->assertSame('beheer', $user->name);
        $this->assertSame($oldHash, $user->password);
        $this->assertTrue(Auth::attempt(['username' => 'beheer', 'password' => self::OLD_PASSWORD]));
    }
}
