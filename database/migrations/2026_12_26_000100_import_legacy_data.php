<?php

use App\Support\Legacy\LegacyImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(LegacyImporter::class)->import();
    }

    /**
     * Intentionally empty. Imported rows cannot be told apart from rows entered since, so deleting
     * them would destroy data. A full rollback drops the new tables anyway and the old tables are
     * never changed by the import.
     */
    public function down(): void {}
};
