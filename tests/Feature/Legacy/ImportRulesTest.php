<?php

namespace Tests\Feature\Legacy;

use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\Editions\CurrentEdition;
use App\Support\Legacy\LegacyImporter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** The importer rules, with the old tables on a separate connection. */
class ImportRulesTest extends TestCase
{
    use BuildsOldDatabase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useLegacyConnection();
    }

    public function test_it_returns_the_number_of_imported_rows(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');

        $this->assertSame([
            'events' => 1,
            'users' => 1,
            'sponsors' => 2,
            'classrooms' => 3,
            'competition_games' => 2,
            'competition_game_event' => 2,
            'signups' => 5,
            'competition_game_signup' => 3,
        ], $this->import());
    }

    public function test_null_bits_become_false_and_strings_are_trimmed(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');

        $this->import();

        $kim = Signup::where('email', 'kim@example.com')->sole();
        $this->assertFalse($kim->is_visitor);
        $this->assertFalse($kim->wants_snack_car);
        $this->assertFalse($kim->is_present);
        $this->assertFalse($kim->has_paid_snack_car);
        $this->assertNull($kim->classroom_id);

        $piet = Signup::where('email', 'piet@example.com')->sole();
        $this->assertSame('Piët', $piet->first_name);
        $this->assertTrue($piet->is_visitor);
        $this->assertTrue($piet->is_present);
        $this->assertTrue($piet->has_paid_snack_car);
        $this->assertNull($piet->classroom_id);
    }

    public function test_an_unknown_classroom_is_created_without_capacity(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');

        $this->import();

        $classroom = Signup::where('email', 'klaas@example.com')->sole()->classroom;
        $this->assertSame('Z9', $classroom->number);
        $this->assertSame(0, $classroom->capacity);
        $this->assertTrue(Classroom::withOccupancy(app(CurrentEdition::class)->active())->findOrFail($classroom->id)->isFull());
    }

    public function test_orphaned_competition_rows_are_skipped_and_logged(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        Log::spy();

        $this->import();

        $this->assertSame(3, DB::table('competition_game_signup')->count());
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message) => str_contains($message, 'orphaned'))
            ->twice();
    }

    public function test_signups_without_a_date_are_refused(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        DB::connection('legacy')->table('Date')->delete();

        try {
            $this->import();
            $this->fail('The import should have stopped.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Date table has no date', $exception->getMessage());
        }

        $this->assertSame(0, User::count());
        $this->assertSame(0, Sponsor::count());
        $this->assertSame(0, Signup::count());
    }

    public function test_without_signups_and_date_the_rest_is_still_imported_and_old_hot_laps_stay_behind(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        DB::connection('legacy')->table('Date')->delete();
        DB::connection('legacy')->table('SignUp')->delete();

        $this->import();

        $this->assertSame(0, Event::count());
        $this->assertSame(0, DB::table('competition_game_event')->count());
        $this->assertSame(1, User::count());
        $this->assertSame(2, Sponsor::count());
        $this->assertFalse(Schema::hasTable('hot_laps'));
        $this->assertSame(2, DB::connection('legacy')->table('f1HotLaps')->count());
    }

    public function test_it_refuses_a_target_with_an_event(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        Event::factory()->create();

        $this->expectExceptionMessage('events is not empty');

        $this->import();
    }

    public function test_it_refuses_a_target_with_a_signup(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        $this->import();
        $event = Event::sole();

        try {
            $this->import();
            $this->fail('The second import should have been refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('not empty', $exception->getMessage());
        }

        $this->assertSame(5, $event->signups()->count());
        $this->assertSame(1, User::count());
    }

    /** SQL Server accepts 2100 parameters per statement. */
    public function test_it_imports_more_rows_than_fit_in_one_statement(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        $legacy = DB::connection('legacy');

        foreach (array_chunk(range(1000, 1299), 100) as $ids) {
            $legacy->table('SignUp')->insert(array_map(
                fn (int $id) => $this->oldSignup($id, ['StudentEmail' => "s{$id}@example.com", 'Classroom' => 'A1.01']),
                $ids,
            ));
            $legacy->table('SignUpCompetition')->insert(array_merge(...array_map(
                fn (int $id) => [['CompetitionPersonId' => $id, 'GameId' => 3], ['CompetitionPersonId' => $id, 'GameId' => 7]],
                $ids,
            )));
        }

        $counts = $this->import();

        $this->assertSame(305, $counts['signups']);
        $this->assertSame(603, $counts['competition_game_signup']);
    }

    /** The real column types are unknown, so text columns and missing columns must work too. */
    public function test_it_tolerates_other_column_types_and_missing_columns_and_tables(): void
    {
        $schema = Schema::connection('legacy');
        $schema->create('Date', fn (Blueprint $table) => $table->string('NachtVanCuijkDate'));
        $schema->create('snackcarPrice', fn (Blueprint $table) => $table->string('price'));
        $schema->create('SignUp', function (Blueprint $table) {
            foreach (['PersonId', 'Firstname', 'StudentEmail', 'Visitor', 'SnackCar', 'Classroom'] as $column) {
                $table->string($column)->nullable();
            }
        });
        $schema->create('Sponsors', fn (Blueprint $table) => $table->string('SponsorName'));

        $legacy = DB::connection('legacy');
        $legacy->table('Date')->insert(['NachtVanCuijkDate' => '2023-12-21 17:00:00.0000000']);
        $legacy->table('snackcarPrice')->insert(['price' => '€ 7,50']);
        $legacy->table('SignUp')->insert([
            ['PersonId' => '1', 'Firstname' => 'Jan', 'StudentEmail' => 'jan@example.com', 'Visitor' => '1', 'SnackCar' => 'false', 'Classroom' => null],
            ['PersonId' => '2', 'Firstname' => null, 'StudentEmail' => 'kim@example.com', 'Visitor' => '0', 'SnackCar' => 'True', 'Classroom' => '101'],
        ]);
        $legacy->table('Sponsors')->insert(['SponsorName' => 'AVM']);

        $this->import();

        $this->assertSame('2023-12-21 17:00:00', Event::sole()->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('7.50', Event::sole()->snack_car_price);
        $jan = Signup::where('email', 'jan@example.com')->sole();
        $this->assertTrue($jan->is_visitor);
        $this->assertFalse($jan->wants_snack_car);
        $this->assertSame('', $jan->last_name);
        $kim = Signup::where('email', 'kim@example.com')->sole();
        $this->assertFalse($kim->is_visitor);
        $this->assertTrue($kim->wants_snack_car);
        $this->assertSame('101', $kim->classroom->number);
        $this->assertSame('', Sponsor::sole()->logo_path);
        $this->assertNull(Sponsor::sole()->website_url);
        $this->assertSame(0, User::count());
    }

    public function test_it_accepts_a_whole_number_as_price(): void
    {
        $schema = Schema::connection('legacy');
        $schema->create('Date', fn (Blueprint $table) => $table->dateTime('NachtVanCuijkDate'));
        $schema->create('snackcarPrice', fn (Blueprint $table) => $table->integer('price'));
        DB::connection('legacy')->table('Date')->insert(['NachtVanCuijkDate' => '2023-12-21T17:00:00']);
        DB::connection('legacy')->table('snackcarPrice')->insert(['price' => 8]);

        $this->import();

        $this->assertSame('8.00', Event::sole()->snack_car_price);
    }

    public function test_duplicate_users_and_classrooms_and_long_values_do_not_stop_the_import(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        $legacy = DB::connection('legacy');
        // Without the key of the standard test table, the old data may contain doubles.
        Schema::connection('legacy')->drop('Users');
        Schema::connection('legacy')->create('Users', function (Blueprint $table) {
            $table->string('Username');
            $table->string('UserPassword');
        });
        $first = password_hash('first', PASSWORD_BCRYPT, ['cost' => 4]);
        $legacy->table('Users')->insert([
            ['Username' => 'admin', 'UserPassword' => $first],
            ['Username' => 'Admin ', 'UserPassword' => password_hash('second', PASSWORD_BCRYPT, ['cost' => 4])],
        ]);
        $legacy->table('Classrooms')->insert(['ClassroomId' => 12, 'ClassroomNumber' => 'a1.01', 'ClassroomLimit' => 99]);
        $legacy->table('SignUp')->where('PersonId', 107)->update(['StudentNumber' => str_repeat('9', 80)]);

        $this->import();

        $this->assertSame([$first], User::pluck('password')->all());
        $this->assertSame(20, Classroom::where('number', 'A1.01')->sole()->capacity);
        $this->assertSame(str_repeat('9', 50), Signup::where('email', 'kim@example.com')->sole()->student_number);
    }

    /** The signups of an imported edition are open only while its night is still to come. */
    #[DataProvider('dates')]
    public function test_signups_open_only_for_a_night_that_is_to_come(string $date, bool $open): void
    {
        $this->travelTo('2026-06-01 12:00:00');
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        DB::connection('legacy')->table('Date')->update(['NachtVanCuijkDate' => $date]);

        $this->import();

        $this->assertSame($open, Event::sole()->signups_open);
        $this->assertTrue(Event::sole()->is_active);
    }

    /** @return array<string, array{string, bool}> */
    public static function dates(): array
    {
        return ['past' => ['2026-05-31T17:00:00', false], 'future' => ['2026-12-04T17:00:00', true]];
    }

    public function test_a_password_that_is_no_bcrypt_hash_is_skipped_and_reported(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        $legacy = DB::connection('legacy');
        $legacy->table('Users')->insert(['Username' => 'plain', 'UserPassword' => md5('secret')]);
        Log::spy();

        $this->import();

        $this->assertNull(User::where('username', 'plain')->first());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'not a bcrypt hash')
            && $context === ['username' => 'plain']);
    }

    public function test_a_stored_password_that_is_no_bcrypt_hash_refuses_the_login_without_an_error(): void
    {
        DB::table('users')->insert(['name' => 'oud', 'username' => 'oud', 'password' => md5('secret')]);

        $this->post(route('panel.login'), ['username' => 'oud', 'password' => 'secret'])
            ->assertRedirect()->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_a_sponsor_link_without_a_scheme_gets_https(): void
    {
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        $sponsors = DB::connection('legacy')->table('Sponsors');
        $sponsors->where('SponsorName', 'Ubisoft')->update(['SponsorWeblink' => 'www.ubisoft.com/nl']);

        $this->import();

        $this->assertSame('https://www.ubisoft.com/nl', Sponsor::where('name', 'Ubisoft')->sole()->website_url);
        $this->assertNull(Sponsor::where('name', 'Unicenter')->sole()->website_url);
    }

    public function test_a_table_without_its_essential_column_is_not_skipped_silently(): void
    {
        Schema::connection('legacy')->create('SignUp', fn (Blueprint $table) => $table->string('Mail'));

        $this->expectExceptionMessage('table SignUp has no column StudentEmail');

        $this->import();
    }

    /** @return array<string, int> */
    private function import(): array
    {
        return app(LegacyImporter::class)->import();
    }
}
