<?php

use App\Enums\StandardPage;
use App\Models\Event;
use App\Services\Content\BlockService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Editions that already exist get the standard contact page, unless that page has blocks. */
    public function up(): void
    {
        $without = Event::query()
            ->whereDoesntHave('blocks', fn ($blocks) => $blocks->where('page', StandardPage::Contact->value))
            ->orderBy('id')
            ->get();

        foreach ($without as $event) {
            app(BlockService::class)->createDefaults($event, [StandardPage::Contact]);
        }
    }

    /** Nothing is removed: the blocks may have been changed since. */
    public function down(): void {}
};
