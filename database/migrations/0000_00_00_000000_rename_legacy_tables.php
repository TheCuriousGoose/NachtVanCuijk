<?php

use App\Support\Legacy\LegacyImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the tables of the old site out of the way when this application uses the old database.
 * SQL Server names are case-insensitive, so Users, Sponsors and Classrooms would collide with
 * the new tables. Does nothing on a fresh database. No data is changed or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (LegacyImporter::TABLES as $table => $oldColumn) {
            $this->rename($table, LegacyImporter::PREFIX.$table, $oldColumn);
        }
    }

    public function down(): void
    {
        foreach (LegacyImporter::TABLES as $table => $oldColumn) {
            $this->rename(LegacyImporter::PREFIX.$table, $table, $oldColumn);
        }
    }

    private function rename(string $from, string $to, string $oldColumn): void
    {
        if (Schema::hasTable($from) && Schema::hasColumn($from, $oldColumn)) {
            // Schema qualified, because SQL Server's sp_rename reads a bare "Date" as the system type.
            Schema::rename(Schema::getCurrentSchemaName().'.'.$from, $to);
        }
    }
};
