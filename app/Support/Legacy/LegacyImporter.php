<?php

namespace App\Support\Legacy;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Copies the data of the old site into the new tables. The old tables are only read.
 *
 * The source is the connection named in config('database.legacy_connection'), or else the
 * default connection, where the first migration renamed the old tables to legacy_<OldName>.
 */
class LegacyImporter
{
    /** Old table name => a column that only the old table has. */
    public const array TABLES = [
        'Date' => 'NachtVanCuijkDate',
        'snackcarPrice' => 'price',
        'Classrooms' => 'ClassroomNumber',
        'SignUp' => 'StudentEmail',
        'Sponsors' => 'SponsorName',
        'CompetitionGames' => 'GameTitle',
        'SignUpCompetition' => 'CompetitionPersonId',
        'f1HotLaps' => 'hotlap_time',
        'Users' => 'UserPassword',
    ];

    public const string PREFIX = 'legacy_';

    /** Old names that the new schema uses too (SQL Server names are case-insensitive). */
    private const array SHARED_NAMES = ['Classrooms', 'Sponsors', 'Users'];

    private const string EVENT_NAME = 'Nacht van Cuijk';

    private Connection $source;

    /** @var array<string, string> Old table name => the name it has in the source. */
    private array $tables = [];

    /** @var array<string, int> Lower-cased classroom number => new id. */
    private array $classroomIds = [];

    private DateTimeInterface $now;

    /**
     * @return array<string, int> Number of imported rows per new table, empty when there is nothing to import.
     *
     * @throws RuntimeException when the data cannot be imported completely; nothing is written then.
     */
    public function import(): array
    {
        $legacy = config('database.legacy_connection') ?: null;

        $this->source = DB::connection($legacy);
        $this->tables = $this->locateTables($legacy !== null);
        $this->classroomIds = [];
        $this->now = now();

        if ($this->tables === []) {
            if ($legacy !== null) {
                Log::warning('Legacy import: no old tables found on the legacy connection.', ['connection' => $legacy]);
            }

            return [];
        }

        $counts = DB::transaction(function (): array {
            $this->assertTargetIsEmpty();

            $signups = $this->rows('SignUp')->sortBy(fn (array $row) => (int) ($row['personid'] ?? 0));
            $laps = $this->rows('f1HotLaps');
            $eventId = $this->importEvent($signups->isNotEmpty() || $laps->isNotEmpty());

            $this->importUsers();
            $this->importSponsors();
            $this->importClassrooms();
            $gameIds = $this->importGames();
            if ($eventId !== null) {
                $this->offerGames($eventId, $gameIds);
            }
            $signupIds = $eventId === null ? [] : $this->importSignups($signups, $eventId);
            $this->importCompetitionEntries($signupIds, $gameIds);
            if ($eventId !== null) {
                $this->importHotLaps($laps, $eventId);
            }

            return collect(['events', 'users', 'sponsors', 'classrooms', 'competition_games', 'competition_game_event', 'signups', 'competition_game_signup', 'hot_laps'])
                ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])
                ->all();
        });

        Log::info('Legacy import finished.', $counts);

        return $counts;
    }

    /** @return array<string, string> */
    private function locateTables(bool $separate): array
    {
        $schema = $this->source->getSchemaBuilder();
        $found = [];

        foreach (self::TABLES as $table => $oldColumn) {
            $name = collect([self::PREFIX.$table, $table])->first(
                fn (string $candidate) => $schema->hasTable($candidate) && $schema->hasColumn($candidate, $oldColumn),
            );

            if ($name !== null) {
                $found[$table] = $name;

                continue;
            }

            // A table that is there but does not look as expected must not be skipped silently.
            $isOldTable = $schema->hasTable(self::PREFIX.$table)
                || (($separate || ! in_array($table, self::SHARED_NAMES, true)) && $schema->hasTable($table));

            if ($isOldTable) {
                throw new RuntimeException("Legacy import: table {$table} has no column {$oldColumn}; nothing was imported.");
            }
        }

        return $found;
    }

    /**
     * All rows of an old table with lower-cased column names; empty when the table does not exist.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(string $table): Collection
    {
        if (! isset($this->tables[$table])) {
            return collect();
        }

        return $this->source->table($this->tables[$table])->get()
            ->map(fn (object $row) => array_change_key_case((array) $row));
    }

    private function assertTargetIsEmpty(): void
    {
        foreach (['events', 'signups'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("Legacy import: the target table {$table} is not empty; refusing to import.");
            }
        }
    }

    private function importEvent(bool $isRequired): ?int
    {
        $dates = $this->rows('Date')
            ->map(fn (array $row) => $this->dateTime($row['nachtvancuijkdate'] ?? null))
            ->filter()
            ->sort()
            ->values();

        if ($dates->isEmpty()) {
            if ($isRequired) {
                throw new RuntimeException('Legacy import: there are signups or hot laps but the Date table has no date. Add the event date to the old Date table and run the import again.');
            }

            return null;
        }

        if ($dates->count() > 1) {
            Log::warning('Legacy import: the Date table has several rows, using the latest date.');
        }

        return $this->insert('events', [
            'name' => self::EVENT_NAME,
            'starts_at' => $dates->last(),
            'snack_car_price' => $this->price($this->rows('snackcarPrice')->first()['price'] ?? null),
            'is_active' => true,
            'signups_open' => true,
        ]);
    }

    private function importUsers(): void
    {
        $seen = [];

        foreach ($this->rows('Users') as $row) {
            $username = $this->text($row['username'] ?? null, 'Users.Username');
            // Verbatim, apart from the padding of a fixed width column.
            $password = rtrim((string) ($row['userpassword'] ?? ''));
            $key = mb_strtolower($username);

            if ($username === '' || $password === '' || isset($seen[$key])) {
                Log::warning('Legacy import: skipped a user without username or password, or with a duplicate username.');

                continue;
            }

            $seen[$key] = true;

            // The query builder bypasses the "hashed" cast, so the old hash is stored as it is.
            $this->insert('users', ['name' => $username, 'username' => $username, 'password' => $password]);
        }
    }

    private function importSponsors(): void
    {
        foreach ($this->rows('Sponsors') as $row) {
            $this->insert('sponsors', [
                'name' => $this->text($row['sponsorname'] ?? null, 'Sponsors.SponsorName'),
                'logo_path' => $this->text($row['sponsorlogo'] ?? null, 'Sponsors.SponsorLogo'),
                'website_url' => $this->text($row['sponsorweblink'] ?? null, 'Sponsors.SponsorWeblink') ?: null,
            ]);
        }
    }

    private function importClassrooms(): void
    {
        foreach ($this->rows('Classrooms') as $row) {
            $number = $this->text($row['classroomnumber'] ?? null, 'Classrooms.ClassroomNumber', 50);

            if ($number === '' || isset($this->classroomIds[mb_strtolower($number)])) {
                Log::warning('Legacy import: skipped a classroom without number or with a duplicate number.', ['number' => $number]);

                continue;
            }

            $this->createClassroom($number, max(0, (int) ($row['classroomlimit'] ?? 0)));
        }
    }

    private function createClassroom(string $number, int $capacity): int
    {
        return $this->classroomIds[mb_strtolower($number)] = $this->insert('classrooms', [
            'number' => $number,
            'capacity' => $capacity,
        ]);
    }

    /** Old signups refer to a classroom by its number. An unknown number is created with no capacity. */
    private function classroomId(mixed $value): ?int
    {
        $number = $this->text($value, 'SignUp.Classroom', 50);

        if ($number === '') {
            return null;
        }

        if (isset($this->classroomIds[mb_strtolower($number)])) {
            return $this->classroomIds[mb_strtolower($number)];
        }

        Log::warning('Legacy import: created a classroom that only occurs in SignUp.', ['number' => $number]);

        return $this->createClassroom($number, 0);
    }

    /** @return array<int|string, int> Old GameId => new id. */
    private function importGames(): array
    {
        $ids = [];

        foreach ($this->rows('CompetitionGames') as $row) {
            $id = $this->insert('competition_games', [
                'title' => $this->text($row['gametitle'] ?? null, 'CompetitionGames.GameTitle'),
                'image_path' => $this->text($row['gameimage'] ?? null, 'CompetitionGames.GameImage'),
            ]);

            // Without an old id the game still exists, but no competition entry can point to it.
            $ids[(string) ($row['gameid'] ?? "new-{$id}")] = $id;
        }

        return $ids;
    }

    /**
     * The old site had one edition, which offered every game.
     *
     * @param  array<string, int>  $gameIds
     */
    private function offerGames(int $eventId, array $gameIds): void
    {
        $this->insertMany('competition_game_event', array_map(
            fn (int $gameId) => ['event_id' => $eventId, 'competition_game_id' => $gameId],
            array_values($gameIds),
        ));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $signups
     * @return array<string, int> Old PersonId => new id.
     */
    private function importSignups(Collection $signups, int $eventId): array
    {
        $ids = [];

        // One insert per row: each new id is needed for the competition entries.
        // wants_updates is left at its default, false: the old site never asked for consent.
        foreach ($signups as $row) {
            $id = $this->insert('signups', [
                'event_id' => $eventId,
                'classroom_id' => $this->classroomId($row['classroom'] ?? null),
                'first_name' => $this->text($row['firstname'] ?? null, 'SignUp.Firstname'),
                'last_name' => $this->text($row['lastname'] ?? null, 'SignUp.Lastname'),
                'student_number' => $this->text($row['studentnumber'] ?? null, 'SignUp.StudentNumber', 50),
                'email' => $this->text($row['studentemail'] ?? null, 'SignUp.StudentEmail'),
                'is_visitor' => $this->bool($row['visitor'] ?? null),
                'wants_snack_car' => $this->bool($row['snackcar'] ?? null),
                'is_present' => $this->bool($row['present'] ?? null),
                'has_paid_snack_car' => $this->bool($row['paidsnackcar'] ?? null),
            ]);

            if (isset($row['personid'])) {
                $ids[(string) $row['personid']] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $signupIds
     * @param  array<string, int>  $gameIds
     */
    private function importCompetitionEntries(array $signupIds, array $gameIds): void
    {
        $entries = [];

        foreach ($this->rows('SignUpCompetition') as $row) {
            $signupId = $signupIds[(string) ($row['competitionpersonid'] ?? '')] ?? null;
            $gameId = $gameIds[(string) ($row['gameid'] ?? '')] ?? null;

            if ($signupId === null || $gameId === null) {
                Log::warning('Legacy import: skipped an orphaned competition entry.', [
                    'CompetitionPersonId' => $row['competitionpersonid'] ?? null,
                    'GameId' => $row['gameid'] ?? null,
                ]);

                continue;
            }

            // Keyed on the pair, which collapses duplicates.
            $entries["{$signupId}-{$gameId}"] = ['signup_id' => $signupId, 'competition_game_id' => $gameId];
        }

        $this->insertMany('competition_game_signup', array_values($entries));
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    private function importHotLaps(Collection $rows, int $eventId): void
    {
        $laps = [];

        foreach ($rows as $row) {
            $milliseconds = $this->milliseconds($row['hotlap_time'] ?? null);

            if ($milliseconds === null) {
                Log::warning('Legacy import: skipped a hot lap without a readable time.');

                continue;
            }

            $laps[] = [
                'event_id' => $eventId,
                'name' => $this->text($row['name'] ?? null, 'f1HotLaps.name'),
                'lap_time_ms' => $milliseconds,
            ];
        }

        $this->insertMany('hot_laps', $laps);
    }

    /** @param  array<string, mixed>  $values */
    private function insert(string $table, array $values): int
    {
        return (int) DB::table($table)->insertGetId($values + ['created_at' => $this->now, 'updated_at' => $this->now]);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function insertMany(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $rows = array_map(fn (array $row) => $row + ['created_at' => $this->now, 'updated_at' => $this->now], $rows);

        // SQL Server allows 2100 parameters per statement and 1000 rows per insert.
        foreach (array_chunk($rows, min(1000, intdiv(2000, count($rows[0])))) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    private function text(mixed $value, string $source, int $max = 255): string
    {
        $text = trim((string) $value);

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        Log::warning("Legacy import: shortened a value of {$source} to {$max} characters.");

        return rtrim(mb_substr($text, 0, $max));
    }

    private function bool(mixed $value): bool
    {
        if (! is_string($value)) {
            return (bool) $value;
        }

        $value = strtolower(trim($value));

        return is_numeric($value)
            ? (float) $value !== 0.0
            : in_array($value, ['true', 'yes', 'ja', "\x01"], true);
    }

    /** Accepts numbers and strings such as "7.50", "7,50", "7,-" or "€ 7,50". */
    private function price(mixed $value): string
    {
        $price = rtrim((string) preg_replace('/[^\d,.\-]/', '', (string) $value), ',.-');
        $price = str_replace(',', '.', $price);

        if (! is_numeric($price)) {
            if ($value !== null) {
                Log::warning('Legacy import: unreadable snack car price, using 0.');
            }

            return '0.00';
        }

        return number_format((float) $price, 2, '.', '');
    }

    /** Wall-clock time as "Y-m-d H:i:s". */
    private function dateTime(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        // SQL Server can return up to seven decimals.
        $value = (string) preg_replace('/(\d{1,2}:\d{2}:\d{2})\.\d+/', '$1', $value);

        return CarbonImmutable::parse($value)->format('Y-m-d H:i:s');
    }

    /** Converts a SQL time such as "00:01:16.3300000" to milliseconds. */
    private function milliseconds(mixed $value): ?int
    {
        if ($value instanceof DateTimeInterface) {
            $value = $value->format('H:i:s.u');
        }

        if (! preg_match('/(\d{1,2}):(\d{2}):(\d{2})(?:\.(\d+))?\s*$/', (string) $value, $parts)) {
            return null;
        }

        $seconds = (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) $parts[3];

        return $seconds * 1000 + (int) str_pad(substr($parts[4] ?? '', 0, 3), 3, '0');
    }
}
