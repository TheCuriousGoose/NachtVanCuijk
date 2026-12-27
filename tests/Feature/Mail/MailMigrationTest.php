<?php

namespace Tests\Feature\Mail;

use App\Models\Signup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Legacy\MigratesOldDatabase;
use Tests\TestCase;

/** The mail migrations are added to databases that already hold data. */
class MailMigrationTest extends TestCase
{
    use MigratesOldDatabase;

    public function test_they_can_be_added_to_and_removed_from_filled_tables(): void
    {
        $this->runMigrations();
        $added = collect(File::files(database_path('migrations')))
            ->filter(fn ($file) => $file->getFilename() > '2026_12_26_000100_import_legacy_data.php')
            ->count();
        $this->artisan('migrate:rollback', ['--step' => $added])->assertSuccessful()->run();
        $this->assertFalse(Schema::hasColumn('signups', 'wants_updates'));
        $this->assertFalse(Schema::hasTable('mailings'));

        $eventId = DB::table('events')->insertGetId(['name' => 'Oud', 'starts_at' => '2023-12-21T17:00:00']);
        DB::table('signups')->insert([
            'event_id' => $eventId, 'first_name' => 'Jan', 'last_name' => 'Jansen', 'student_number' => '1', 'email' => 'jan@example.com',
        ]);

        $this->runMigrations();

        $signup = Signup::sole();
        $this->assertFalse($signup->wants_updates);
        $this->assertNull($signup->confirmation_sent_at);
        $this->assertNull($signup->confirmation_failed_at);

        // And back again, which on SQL Server has to drop the default constraint first.
        $this->artisan('migrate:rollback', ['--step' => $added])->assertSuccessful()->run();
        $this->assertSame(1, DB::table('signups')->count());
        $this->assertFalse(Schema::hasColumn('signups', 'wants_updates'));
    }
}
