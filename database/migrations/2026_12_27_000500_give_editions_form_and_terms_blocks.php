<?php

use App\Enums\StandardPage;
use App\Models\Event;
use App\Services\Content\BlockService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Editions that already exist get the standard signup, confirmation, competition and terms pages,
     * each one only when the edition has no blocks for that page.
     */
    public function up(): void
    {
        $pages = [StandardPage::Signup, StandardPage::Confirmation, StandardPage::Competitions, StandardPage::Terms];

        foreach (Event::query()->orderBy('id')->get() as $event) {
            $used = $event->blocks()->toBase()->distinct()->pluck('page')->all();
            $missing = array_values(array_filter($pages, fn (StandardPage $page) => ! in_array($page->value, $used, true)));

            if ($missing !== []) {
                app(BlockService::class)->createDefaults($event, $missing);
            }
        }
    }

    /** Nothing is removed: the blocks may have been changed since. */
    public function down(): void {}
};
