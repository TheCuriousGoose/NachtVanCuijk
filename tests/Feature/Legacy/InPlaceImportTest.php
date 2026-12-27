<?php

namespace Tests\Feature\Legacy;

use App\Models\Event;
use App\Models\Signup;
use App\Support\Legacy\LegacyImporter;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** The new application uses the old database: old tables are renamed to legacy_<OldName>. */
class InPlaceImportTest extends TestCase
{
    use MigratesOldDatabase;

    public function test_it_renames_the_old_tables_and_imports_their_data(): void
    {
        $this->createOldTables();
        $this->seedOldData();
        $before = $this->oldRows();
        $oldHash = DB::table('Users')->value('UserPassword');

        $this->runMigrations();

        $this->assertSeededDataWasImported($oldHash);
        $this->assertSame($before, $this->oldRows(prefix: 'legacy_'));
        $this->assertTrue(Schema::hasColumn('users', 'username'));
        $this->assertFalse(Schema::hasColumn('users', 'UserPassword'));
        $this->assertFalse(Schema::hasColumn('sponsors', 'SponsorName'));
        $this->assertFalse(Schema::hasColumn('classrooms', 'ClassroomNumber'));
    }

    public function test_rolling_back_restores_the_old_names_and_data(): void
    {
        $this->createOldTables();
        $this->seedOldData();
        $before = $this->oldRows();
        $this->runMigrations();

        $this->rollBackMigrations();

        $this->assertEqualsCanonicalizing(
            [...array_keys(LegacyImporter::TABLES), 'migrations'],
            $this->tableNames(),
        );
        $this->assertTrue(Schema::hasColumn('Users', 'UserPassword'));
        $this->assertTrue(Schema::hasColumn('Sponsors', 'SponsorName'));
        $this->assertTrue(Schema::hasColumn('Classrooms', 'ClassroomNumber'));
        $this->assertSame($before, $this->oldRows());

        // And the same database can be migrated again.
        $this->runMigrations();
        $this->assertSame(5, Signup::count());
    }

    public function test_signups_without_a_date_stop_the_import_until_the_date_is_added(): void
    {
        $this->createOldTables();
        $this->seedOldData();
        DB::table('Date')->delete();

        try {
            $this->artisan('migrate')->run();
            $this->fail('The import should have stopped.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Date table has no date', $exception->getMessage());
        }

        $this->assertNothingImported();
        $this->assertSame(5, DB::table('legacy_SignUp')->count());

        DB::table('legacy_Date')->insert(['NachtVanCuijkDate' => '2023-12-21T17:00:00']);
        $this->runMigrations();

        $this->assertSame(5, Signup::count());
    }

    public function test_a_failure_halfway_leaves_no_partial_import(): void
    {
        $this->createOldTables();
        $this->seedOldData();
        $fail = true;
        DB::listen(function (QueryExecuted $query) use (&$fail): void {
            if ($fail && preg_match('/^insert into .competition_game_signup./i', $query->sql)) {
                throw new RuntimeException('Simulated failure.');
            }
        });

        try {
            $this->artisan('migrate')->run();
            $this->fail('The import should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure.', $exception->getMessage());
        }

        $this->assertNothingImported();

        $fail = false;
        $this->runMigrations();
        $this->assertSame(5, Signup::count());
    }

    public function test_a_fresh_database_is_left_alone(): void
    {
        $this->runMigrations();

        $this->assertNothingImported();
        $this->assertSame([], preg_grep('/^legacy_/i', $this->tableNames()));

        $this->rollBackMigrations();
        $this->assertSame(['migrations'], $this->tableNames());
    }

    private function assertNothingImported(): void
    {
        $this->assertSame(0, Event::count());

        foreach (['signups', 'classrooms', 'sponsors', 'competition_games', 'competition_game_event', 'competition_game_signup', 'users'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }
}
