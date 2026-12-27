<?php

use App\Models\Event;
use App\Services\Content\BlockService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Every edition that exists, imported ones included, gets the pages the site showed until now. */
    public function up(): void
    {
        foreach (Event::query()->whereDoesntHave('blocks')->orderBy('id')->get() as $event) {
            app(BlockService::class)->createDefaults($event);
        }
    }

    public function down(): void
    {
        DB::table('event_blocks')->delete();
    }
};
