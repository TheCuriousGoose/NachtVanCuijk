<?php

use App\Models\MenuColumn;
use App\Models\MenuItem;
use App\Support\Settings\DefaultMenuBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Puts today's menu and footer in the new tables, so the site looks the same afterwards. */
return new class extends Migration
{
    public function up(): void
    {
        if (MenuItem::query()->exists() || MenuColumn::query()->exists()) {
            return;
        }

        DB::transaction(fn () => DefaultMenuBuilder::store());
    }

    public function down(): void
    {
        // The tables go with the migration before this one.
    }
};
