<?php

namespace Tests\Feature\Content;

use App\Enums\BlockPage;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Services\Content\PageBlocks;
use App\Services\Images\ImageUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PageBlocksTest extends ContentTestCase
{
    private PageBlocks $blocks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->blocks = app(PageBlocks::class);
    }

    public function test_editing_a_copied_edition_leaves_the_other_unchanged(): void
    {
        $source = $this->edition();
        $before = $this->contents($source);
        $copy = Event::factory()->create();

        $this->blocks->copy($source, $copy);
        $this->assertSame($before, $this->contents($copy));

        $block = $copy->blocks()->forPage(BlockPage::Home)->where('type', 'facts')->sole();
        $block->update(['title' => 'Nieuw', 'is_visible' => false]);
        $block->items->first()->update(['title' => 'Anders']);
        $block->items->last()->delete();
        $copy->blocks()->forPage(BlockPage::Home)->where('type', 'steps')->sole()->delete();

        $this->assertSame($before, $this->contents($source));

        // And the other way round.
        $changed = $this->contents($copy);
        $source->blocks()->update(['title' => 'Bron aangepast']);
        $this->assertSame($changed, $this->contents($copy));
    }

    public function test_copying_an_edition_without_pages_gives_the_standard_content(): void
    {
        $copy = Event::factory()->create();

        $this->blocks->copy(Event::factory()->create(), $copy);

        $this->assertGreaterThan(10, $copy->blocks()->count());
    }

    public function test_a_shared_photo_survives_until_the_last_block_is_gone(): void
    {
        $path = $this->storedPhoto();
        $event = Event::factory()->create();
        $first = EventBlock::factory()->for($event)->photos()->create(['image_path' => $path]);
        $copy = Event::factory()->create();
        $this->blocks->copy($event, $copy);
        $item = EventBlockItem::factory()->for(EventBlock::factory()->for($event)->photos()->create(['position' => 2]), 'block')->create(['image_path' => $path]);

        foreach ([$first, $copy->blocks()->sole()] as $block) {
            $block->delete();
            $this->blocks->release([$path]);
            $this->assertFilesExist($path);
        }

        $item->block->delete();
        $this->blocks->release([$path]);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_bundled_photos_are_never_deleted(): void
    {
        $this->blocks->release(['images/home/hero-900.jpg']);

        $this->assertFileExists(public_path('images/home/hero-900.jpg'));
    }

    private function edition(): Event
    {
        $event = Event::factory()->create();
        $this->blocks->createDefaults($event);

        return $event;
    }

    /** Everything an organiser can change, without ids and times. */
    private function contents(Event $event): array
    {
        $skip = ['id', 'event_id', 'event_block_id', 'created_at', 'updated_at'];

        return $event->blocks()->with('items')->orderBy('page')->ordered()->get()->map(fn (EventBlock $block) => [
            array_diff_key($block->getAttributes(), array_flip($skip)),
            $block->items->map(fn (EventBlockItem $item) => array_diff_key($item->getAttributes(), array_flip($skip)))->all(),
        ])->all();
    }

    private function storedPhoto(): string
    {
        return app(ImageUploads::class)->store(UploadedFile::fake()->image('a.jpg', 1800, 900), 'blocks');
    }

    private function assertFilesExist(string $path): void
    {
        foreach (ImageUploads::widths($path, 1800) as $file) {
            $this->assertFileExists(ImageUploads::absolutePath($file));
        }

        $this->assertCount(3, Storage::disk('public')->allFiles());
    }
}
