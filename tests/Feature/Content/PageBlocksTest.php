<?php

namespace Tests\Feature\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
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
        $this->blocks->delete($copy->blocks()->forPage(BlockPage::Home)->where('type', 'steps')->sole());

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

        $this->blocks->delete($first);
        $this->assertFilesExist($path);

        $this->blocks->delete($copy->blocks()->sole());
        $this->assertFilesExist($path);

        $this->blocks->delete($item->block);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_bundled_photos_are_never_deleted(): void
    {
        $block = EventBlock::factory()->create(['image_path' => 'images/home/hero-900.jpg']);

        $this->blocks->delete($block);

        $this->assertFileExists(public_path('images/home/hero-900.jpg'));
    }

    public function test_positions_stay_in_a_row(): void
    {
        $event = Event::factory()->create();
        $first = $this->blocks->add($event, BlockPage::Home, BlockType::TextImage);
        $second = $this->blocks->add($event, BlockPage::Home, BlockType::Facts);
        $third = $this->blocks->add($event, BlockPage::Home, BlockType::Photos);

        // Another page counts on its own.
        $this->assertSame(1, $this->blocks->add($event, BlockPage::About, BlockType::TextImage)->position);
        $this->assertTrue($this->blocks->move($third, -1));
        $this->assertSame([$first->id, $third->id, $second->id], $this->order($event));

        $this->assertFalse($this->blocks->move($first->refresh(), -1));
        $this->assertFalse($this->blocks->move($second->refresh(), 1));

        $copy = $this->blocks->duplicate($first);
        $this->assertSame([$first->id, $copy->id, $third->id, $second->id], $this->order($event));

        $this->assertTrue($this->blocks->delete($third->refresh()));
        $this->assertSame([$first->id, $copy->id, $second->id], $this->order($event));
    }

    public function test_the_hero_stays_first_and_cannot_be_removed(): void
    {
        $event = Event::factory()->create();
        $text = $this->blocks->add($event, BlockPage::Home, BlockType::TextImage);
        $hero = $this->blocks->add($event, BlockPage::Home, BlockType::Hero);

        $this->assertSame([$hero->id, $text->id], $this->order($event));
        $this->assertFalse($this->blocks->delete($hero));
        $this->assertFalse($this->blocks->move($hero->refresh(), 1));
        $this->assertFalse($this->blocks->move($text->refresh(), -1));
        $this->assertNull($this->blocks->duplicate($hero->refresh()));
        $this->assertSame([$hero->id, $text->id], $this->order($event));
    }

    public function test_single_types_and_pages(): void
    {
        $event = Event::factory()->create();

        $this->assertNotNull($this->blocks->add($event, BlockPage::Home, BlockType::Places));
        $this->assertNull($this->blocks->add($event, BlockPage::Home, BlockType::Places));
        $this->assertNull($this->blocks->add($event, BlockPage::About, BlockType::Places));
        $this->assertNull($this->blocks->add($event, BlockPage::Charity, BlockType::Hero));
        $this->assertSame(1, $event->blocks()->count());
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

    /** @return list<int> */
    private function order(Event $event): array
    {
        $blocks = $event->blocks()->forPage(BlockPage::Home)->ordered()->get();
        $this->assertSame(range(1, $blocks->count()), $blocks->pluck('position')->all());

        return $blocks->modelKeys();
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
