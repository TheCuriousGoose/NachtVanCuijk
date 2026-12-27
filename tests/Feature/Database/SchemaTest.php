<?php

namespace Tests\Feature\Database;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Models\TimelineItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('tables')]
    public function test_table_has_exactly_the_expected_columns(string $table, array $columns): void
    {
        $actual = Schema::getColumnListing($table);

        $this->assertEqualsCanonicalizing([...$columns, 'id', 'created_at', 'updated_at'], $actual);
    }

    public static function tables(): array
    {
        return [
            ['users', ['name', 'username', 'password', 'remember_token']],
            ['events', ['name', 'starts_at', 'ends_at', 'location_name', 'location_address', 'snack_car_price', 'is_active', 'signups_open']],
            ['classrooms', ['number', 'capacity']],
            ['signups', ['event_id', 'classroom_id', 'first_name', 'last_name', 'student_number', 'email', 'is_visitor', 'wants_snack_car', 'is_present', 'has_paid_snack_car', 'wants_updates', 'confirmation_sent_at', 'confirmation_failed_at']],
            ['mailings', ['subject', 'body', 'button_label', 'button_url', 'audience', 'event_id', 'exclude_current', 'status', 'created_by', 'started_at', 'finished_at']],
            ['mailing_recipients', ['mailing_id', 'email', 'first_name', 'status', 'claimed_at', 'error', 'sent_at']],
            ['mail_opt_outs', ['email']],
            ['sponsors', ['name', 'logo_path', 'website_url']],
            ['competition_games', ['title', 'image_path']],
            ['competition_game_signup', ['signup_id', 'competition_game_id']],
            ['competition_game_event', ['event_id', 'competition_game_id']],
            ['timeline_items', ['title', 'happened_on', 'description', 'image_path']],
            ['event_blocks', ['event_id', 'page', 'type', 'position', 'is_visible', 'title', 'body', 'button_label', 'button_url', 'image_path', 'image_alt', 'image_focus']],
            ['event_block_items', ['event_block_id', 'position', 'title', 'body', 'icon', 'image_path', 'image_alt', 'image_focus', 'link_label', 'link_url']],
        ];
    }

    public function test_the_default_laravel_tables_are_absent(): void
    {
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
        $this->assertFalse(Schema::hasTable('sessions'));
    }

    public function test_usernames_are_unique(): void
    {
        User::factory()->create(['username' => 'admin']);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create(['username' => 'admin']);
    }

    public function test_classroom_numbers_are_unique(): void
    {
        Classroom::factory()->create(['number' => 'A1.01']);

        $this->expectException(UniqueConstraintViolationException::class);

        Classroom::factory()->create(['number' => 'A1.01']);
    }

    public function test_a_signup_can_enter_a_game_only_once(): void
    {
        $signup = Signup::factory()->create();
        $game = CompetitionGame::factory()->create();
        $signup->competitionGames()->attach($game);

        $this->expectException(UniqueConstraintViolationException::class);

        $signup->competitionGames()->attach($game);
    }

    public function test_duplicate_signups_are_allowed_by_the_database(): void
    {
        $event = Event::factory()->create();

        Signup::factory()->count(2)->for($event)->create(['email' => 'jan@example.com']);

        $this->assertSame(2, $event->signups()->where('email', 'jan@example.com')->count());
    }

    public function test_deleting_a_classroom_keeps_its_signups(): void
    {
        $signup = Signup::factory()->create();

        $signup->classroom->delete();

        $this->assertNull($signup->fresh()->classroom_id);
    }

    public function test_competition_entries_are_deleted_with_their_signup_or_game(): void
    {
        $signup = Signup::factory()->create();
        [$first, $second] = CompetitionGame::factory()->count(2)->create()->all();
        $signup->competitionGames()->attach([$first->id, $second->id]);

        $first->delete();
        $this->assertSame(1, DB::table('competition_game_signup')->count());

        $signup->delete();
        $this->assertSame(0, DB::table('competition_game_signup')->count());
    }

    public function test_an_edition_offers_a_game_only_once(): void
    {
        $event = Event::factory()->create();
        $game = CompetitionGame::factory()->create();
        $event->competitionGames()->attach($game);

        $this->expectException(UniqueConstraintViolationException::class);

        $event->competitionGames()->attach($game);
    }

    public function test_offered_games_are_unlinked_when_the_edition_or_the_game_is_deleted(): void
    {
        [$first, $second] = Event::factory()->count(2)->create()->all();
        [$csgo, $valorant] = CompetitionGame::factory()->count(2)->create()->all();
        $first->competitionGames()->attach([$csgo->id, $valorant->id]);
        $second->competitionGames()->attach([$csgo->id, $valorant->id]);

        $first->delete();
        $this->assertSame(2, DB::table('competition_game_event')->count());

        $csgo->delete();
        $this->assertSame(1, DB::table('competition_game_event')->count());
    }

    public function test_an_event_with_signups_cannot_be_deleted(): void
    {
        $signup = Signup::factory()->create();

        $this->expectException(QueryException::class);

        $signup->event->delete();
    }

    public function test_the_hot_laps_are_gone_and_rolling_back_brings_the_table_back(): void
    {
        $this->assertFalse(Schema::hasTable('hot_laps'));

        $migration = require database_path('migrations/2026_12_27_000410_drop_hot_laps_table.php');

        $migration->down();
        $this->assertTrue(Schema::hasColumns('hot_laps', ['event_id', 'name', 'lap_time_ms']));
        $this->assertContains(['event_id', 'lap_time_ms'], array_column(Schema::getIndexes('hot_laps'), 'columns'));

        $migration->up();
        $this->assertFalse(Schema::hasTable('hot_laps'));
    }

    /** SQL Server logins with a Dutch language read "datetime" strings as year-day-month. */
    public function test_dates_survive_a_dutch_database_login(): void
    {
        $sqlServer = DB::getDriverName() === 'sqlsrv';

        if ($sqlServer) {
            DB::unprepared('SET LANGUAGE Dutch');
        }

        try {
            $event = Event::factory()->create(['starts_at' => '2023-12-21 17:00:00']);

            $this->assertSame('2023-12-21 17:00:00', $event->fresh()->starts_at->format('Y-m-d H:i:s'));
            $this->assertNotNull($event->fresh()->created_at);

            $item = TimelineItem::factory()->create(['happened_on' => '2023-12-21']);

            $this->assertSame('2023-12-21', $item->fresh()->happened_on->format('Y-m-d'));
        } finally {
            if ($sqlServer) {
                DB::unprepared('SET LANGUAGE us_english');
            }
        }
    }
}
