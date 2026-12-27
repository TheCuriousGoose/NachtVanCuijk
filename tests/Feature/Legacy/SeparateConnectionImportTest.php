<?php

namespace Tests\Feature\Legacy;

use App\Models\Signup;
use App\Support\Legacy\LegacyImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** The old database stays separate and is only read. */
class SeparateConnectionImportTest extends TestCase
{
    use MigratesOldDatabase;

    public function test_migrating_imports_from_the_legacy_connection_without_touching_it(): void
    {
        $this->useLegacyConnection();
        $this->createOldTables('legacy');
        $this->seedOldData('legacy');
        $before = $this->oldRows('legacy');
        $oldHash = DB::connection('legacy')->table('Users')->value('UserPassword');

        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if ($query->connectionName === 'legacy' && ! preg_match('/^\s*(select|pragma)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->runMigrations();

        $this->assertSeededDataWasImported($oldHash);
        $this->assertSame([], $writes);
        $this->assertSame($before, $this->oldRows('legacy'));
        $this->assertEqualsCanonicalizing(array_keys(LegacyImporter::TABLES), $this->tableNames('legacy'));
        $this->assertSame([], preg_grep('/^legacy_/i', $this->tableNames()));
    }

    public function test_an_empty_legacy_database_imports_nothing_and_warns(): void
    {
        $this->useLegacyConnection();
        Log::spy();

        $this->runMigrations();

        $this->assertSame(0, Signup::count());
        Log::shouldHaveReceived('warning')->once();
    }
}
