<?php

use App\Enums\BlockPage;
use App\Models\Event;
use App\Services\Content\PageBlocks;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Editions that already exist get the standard contact page, unless that page has blocks. */
    public function up(): void
    {
        $without = Event::query()
            ->whereDoesntHave('blocks', fn ($blocks) => $blocks->where('page', BlockPage::Contact->value))
            ->orderBy('id')
            ->get();

        foreach ($without as $event) {
            app(PageBlocks::class)->createDefaults($event, [BlockPage::Contact]);
        }
    }

    /** Nothing is removed: the blocks may have been changed since. */
    public function down(): void {}
};
