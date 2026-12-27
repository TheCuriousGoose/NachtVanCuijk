<?php

namespace Tests\Feature\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Rules\SafeLink;
use App\Support\Content\DefaultBlocks;
use App\Support\Content\EditionText;
use PHPUnit\Framework\Attributes\DataProvider;

class DefaultBlocksTest extends ContentTestCase
{
    /** @return array<string, array{BlockPage}> */
    public static function pages(): array
    {
        return ['home' => [BlockPage::Home], 'about' => [BlockPage::About], 'charity' => [BlockPage::Charity], 'contact' => [BlockPage::Contact]];
    }

    #[DataProvider('pages')]
    public function test_the_standard_content_keeps_to_the_rules(BlockPage $page): void
    {
        $blocks = DefaultBlocks::for($page);
        $this->assertNotEmpty($blocks);
        $this->assertSame(range(1, $blocks->count()), $blocks->pluck('position')->all());

        foreach ($blocks as $index => $block) {
            $type = $block->type;
            $this->assertFalse($block->exists);
            $this->assertTrue($type->allowedOn($page), $type->value);
            $this->assertTrue($type !== BlockType::Hero || $index === 0, 'The hero is first.');
            $this->assertTrue(! $type->isSingle() || $blocks->where('type', $type)->count() === 1);
            $this->assertLessThanOrEqual($type->maxItems(), $block->items->count(), $type->value);
            $this->assertUsesOnly($type->fields(), $block->getAttributes(), ['title', 'body', 'button_label', 'button_url', 'image_path', 'image_alt', 'image_focus']);
            $this->assertContent($block->getAttributes());

            foreach ($block->items as $item) {
                $this->assertUsesOnly($type->itemFields(), $item->getAttributes(), ['title', 'body', 'icon', 'image_path', 'image_alt', 'image_focus', 'link_label', 'link_url']);
                $this->assertContent($item->getAttributes());
            }
        }
    }

    public function test_dates_times_and_prices_are_placeholders(): void
    {
        $text = collect(BlockPage::cases())
            ->flatMap(fn (BlockPage $page) => DefaultBlocks::for($page))
            ->flatMap(fn (EventBlock $block) => [$block, ...$block->items])
            ->map(fn ($model) => $model->title.' '.$model->body)
            ->implode(' ');

        foreach (['17:00', '7:00', 'december', 'donderdag', '7,50', 'Cuijkstraat'] as $fixed) {
            $this->assertStringNotContainsString($fixed, $text);
        }

        preg_match_all('/\{[^}]*\}/', $text, $found);
        // The call to action block fills the number of signups itself.
        $this->assertSame([], array_diff(array_unique($found[0]), array_keys(EditionText::PLACEHOLDERS), ['{aanmeldingen}']));
    }

    public function test_the_migration_gives_existing_editions_the_pages(): void
    {
        $event = Event::factory()->create();
        $expected = collect(BlockPage::cases())->sum(fn (BlockPage $page) => DefaultBlocks::for($page)->count());
        $migration = require database_path('migrations/2026_12_27_000330_give_editions_default_blocks.php');

        $migration->up();
        // Running it again adds nothing.
        $migration->up();

        $this->assertSame($expected, $event->blocks()->count());
        $facts = $event->blocks()->forPage(BlockPage::Home)->where('type', 'facts')->sole();
        $this->assertSame(['{tijd} t/m {eindtijd}', '100+', '2 keer', '2009'], $facts->items->pluck('title')->all());
    }

    private function assertUsesOnly(array $allowed, array $attributes, array $fields): void
    {
        foreach (array_diff($fields, $allowed) as $field) {
            $this->assertArrayNotHasKey($field, $attributes);
        }
    }

    private function assertContent(array $attributes): void
    {
        foreach (['button_url', 'link_url'] as $field) {
            if (isset($attributes[$field])) {
                $this->assertTrue(SafeLink::allows($attributes[$field]), $attributes[$field]);
            }
        }

        if (isset($attributes['image_path'])) {
            $this->assertFileExists(public_path($attributes['image_path']));
        }

        $this->assertLessThanOrEqual(255, mb_strlen($attributes['title'] ?? ''));
    }
}
