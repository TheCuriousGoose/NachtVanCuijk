<?php

namespace Tests\Feature\Legacy;

use App\Support\Legacy\LegacyImporter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Builds the tables of the old site as they are described by the queries in legacy/. */
trait BuildsOldDatabase
{
    protected const OLD_PASSWORD = 'old-secret-password';

    /** Points the importer at a second, separate database. */
    protected function useLegacyConnection(): void
    {
        $default = config('database.connections.'.config('database.default'));

        $legacy = $default['driver'] === 'sqlite'
            ? ['database' => ':memory:'] + $default
            : ['database' => 'nvc_legacy_test'] + $default;

        static::assertSafeTestDatabase($legacy);

        config(['database.connections.legacy' => $legacy]);
        DB::purge('legacy');
        Schema::connection('legacy')->dropAllTables();
        config(['database.legacy_connection' => 'legacy']);

        $this->beforeApplicationDestroyed(function (): void {
            Schema::connection('legacy')->dropAllTables();
            DB::purge('legacy');
        });
    }

    protected function createOldTables(?string $connection = null): void
    {
        $schema = Schema::connection($connection);

        $schema->create('Date', function (Blueprint $table) {
            $table->dateTime('NachtVanCuijkDate')->nullable();
        });
        $schema->create('snackcarPrice', function (Blueprint $table) {
            $table->decimal('price', 8, 2)->nullable();
        });
        // Named constraints, as SQL Server Management Studio creates them. They survive a rename.
        $schema->create('Classrooms', function (Blueprint $table) {
            $table->integer('ClassroomId');
            $table->string('ClassroomNumber', 50)->nullable();
            $table->integer('ClassroomLimit')->nullable();
            $table->primary('ClassroomId', 'PK_Classrooms');
        });
        $schema->create('SignUp', function (Blueprint $table) {
            $table->integer('PersonId');
            $table->string('Firstname')->nullable();
            $table->string('Lastname')->nullable();
            $table->string('StudentNumber')->nullable();
            $table->string('StudentEmail')->nullable();
            $table->boolean('Visitor')->nullable();
            $table->boolean('SnackCar')->nullable();
            $table->string('Classroom')->nullable();
            $table->boolean('Present')->nullable();
            $table->boolean('PaidSnackCar')->nullable();
            $table->primary('PersonId', 'PK_SignUp');
        });
        $schema->create('Sponsors', function (Blueprint $table) {
            $table->string('SponsorName');
            $table->string('SponsorLogo')->nullable();
            $table->string('SponsorWeblink')->nullable();
            $table->primary('SponsorName', 'PK_Sponsors');
        });
        $schema->create('CompetitionGames', function (Blueprint $table) {
            $table->integer('GameId');
            $table->string('GameTitle')->nullable();
            $table->string('GameImage')->nullable();
            $table->primary('GameId', 'PK_CompetitionGames');
        });
        $schema->create('SignUpCompetition', function (Blueprint $table) {
            $table->integer('CompetitionPersonId')->nullable();
            $table->integer('GameId')->nullable();
        });
        $schema->create('f1HotLaps', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->time('hotlap_time')->nullable();
        });
        $schema->create('Users', function (Blueprint $table) {
            $table->string('Username');
            $table->string('UserPassword');
            $table->primary('Username', 'PK_Users');
        });
    }

    protected function seedOldData(?string $connection = null): void
    {
        $db = DB::connection($connection);

        $db->table('Date')->insert(['NachtVanCuijkDate' => '2023-12-21T17:00:00']);
        $db->table('snackcarPrice')->insert(['price' => 7.50]);
        $db->table('Classrooms')->insert([
            ['ClassroomId' => 10, 'ClassroomNumber' => 'A1.01', 'ClassroomLimit' => 20],
            ['ClassroomId' => 11, 'ClassroomNumber' => 'B2.05 ', 'ClassroomLimit' => 2],
        ]);
        $db->table('SignUp')->insert([
            $this->oldSignup(100, ['Visitor' => false, 'SnackCar' => true, 'Classroom' => 'A1.01']),
            $this->oldSignup(101, ['Firstname' => '  Piët ', 'Lastname' => 'de Vries', 'StudentEmail' => ' piet@example.com ', 'Visitor' => true, 'Classroom' => '', 'Present' => true, 'PaidSnackCar' => true]),
            // The same person again, with the classroom typed in another case.
            $this->oldSignup(105, ['Classroom' => 'a1.01']),
            $this->oldSignup(106, ['Firstname' => 'Klaas', 'StudentEmail' => 'klaas@example.com', 'Classroom' => 'Z9']),
            $this->oldSignup(107, ['Firstname' => 'Kim', 'StudentEmail' => 'kim@example.com']),
        ]);
        $db->table('Sponsors')->insert([
            ['SponsorName' => 'Ubisoft', 'SponsorLogo' => 'images/sponsors/ubisoft.jpg', 'SponsorWeblink' => 'https://www.ubisoft.com'],
            ['SponsorName' => 'Unicenter', 'SponsorLogo' => 'images/sponsors/unicenter.png', 'SponsorWeblink' => ''],
        ]);
        $db->table('CompetitionGames')->insert([
            ['GameId' => 3, 'GameTitle' => 'CS GO', 'GameImage' => 'images/CompetitionGames/csgo.png'],
            ['GameId' => 7, 'GameTitle' => 'Valorant', 'GameImage' => 'images/CompetitionGames/valorant.jpg'],
        ]);
        $db->table('SignUpCompetition')->insert([
            ['CompetitionPersonId' => 100, 'GameId' => 3],
            ['CompetitionPersonId' => 100, 'GameId' => 3],
            ['CompetitionPersonId' => 100, 'GameId' => 7],
            ['CompetitionPersonId' => 105, 'GameId' => 3],
            ['CompetitionPersonId' => 999, 'GameId' => 3],
            ['CompetitionPersonId' => 101, 'GameId' => 99],
        ]);
        $db->table('f1HotLaps')->insert([
            ['name' => 'Alex Cooper', 'hotlap_time' => '00:01:16.3300000'],
            ['name' => 'Bo', 'hotlap_time' => '00:00:59.0050000'],
        ]);
        $db->table('Users')->insert([
            'Username' => 'beheer',
            'UserPassword' => password_hash(self::OLD_PASSWORD, PASSWORD_DEFAULT),
        ]);
    }

    /** @return array<string, mixed> */
    protected function oldSignup(int $id, array $values = []): array
    {
        return $values + [
            'PersonId' => $id,
            'Firstname' => 'Jan',
            'Lastname' => 'Jansen',
            'StudentNumber' => '123456',
            'StudentEmail' => 'jan@example.com',
            'Visitor' => null,
            'SnackCar' => null,
            'Classroom' => null,
            'Present' => null,
            'PaidSnackCar' => null,
        ];
    }

    /**
     * Every row of every old table, to prove that nothing was changed.
     *
     * @return array<string, list<string>>
     */
    protected function oldRows(?string $connection = null, string $prefix = ''): array
    {
        $rows = [];

        foreach (array_keys(LegacyImporter::TABLES) as $table) {
            $rows[$table] = DB::connection($connection)->table($prefix.$table)->get()
                ->map(fn (object $row) => json_encode((array) $row))
                ->sort()
                ->values()
                ->all();
        }

        return $rows;
    }

    /** @return list<string> */
    protected function tableNames(?string $connection = null): array
    {
        return array_column(Schema::connection($connection)->getTables(), 'name');
    }
}
