<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Support\Content\FixedBlocks;
use PHPUnit\Framework\Attributes\DataProvider;

/** Nothing from the browser is taken on trust. */
class DraftValidationTest extends EditorTestCase
{
    /** @param  list<array<string, mixed>>  $blocks */
    private function assertRefused(array $blocks, string $error, BlockPage $page = BlockPage::Home): void
    {
        $revision = $this->open($page)['revision'];

        $this->save($revision, $blocks, $page)->assertStatus(422)->assertJsonValidationErrors($error);
        $this->postJson($this->url('render', $page), ['blocks' => $blocks])->assertStatus(422)->assertJsonValidationErrors($error);
        $this->assertFalse((bool) $this->draft($page)?->hasDraft());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function unsafeValues(): array
    {
        return [
            'script link' => [['button_url' => 'javascript:alert(1)'], 'button_url'],
            'data link' => [['button_url' => 'data:text/html,x'], 'button_url'],
            'link without scheme' => [['button_url' => '//evil.test'], 'button_url'],
            'long title' => [['title' => str_repeat('a', 256)], 'title'],
            'long body' => [['body' => str_repeat('a', 10001)], 'body'],
            'title as list' => [['title' => ['a']], 'title'],
            'null byte' => [['body' => "a\0b"], 'body'],
            'unknown photo' => [['image' => ['path' => 'images/home/logo.png', 'alt' => null, 'focus' => null]], 'image'],
            'path outside' => [['image' => ['path' => '../../.env', 'alt' => null, 'focus' => null]], 'image'],
            'remote photo' => [['image' => ['path' => 'https://evil.test/a.png']], 'image'],
            'photo as text' => [['image' => 'images/home/hero-900.jpg'], 'image'],
            'unknown focus' => [['image' => ['path' => 'images/home/hero-900.jpg', 'focus' => 'x" onload="']], 'image'],
            'visible as text' => [['visible' => 'yes'], 'type'],
        ];
    }

    /** @param  array<string, mixed>  $values */
    #[DataProvider('unsafeValues')]
    public function test_unsafe_values_are_refused(array $values, string $field): void
    {
        $block = $this->block(BlockType::TextImage, ['title' => 'T', 'image_path' => 'images/home/hero-900.jpg']);
        $blocks = $this->open()['blocks'];
        $blocks[0] = [...$blocks[0], ...$values];

        $this->assertRefused($blocks, "b{$block->id}.{$field}");
    }

    public function test_unsafe_values_in_items_are_refused(): void
    {
        $columns = $this->block(BlockType::Columns, [], [['title' => 'A']]);
        $steps = $this->block(BlockType::Steps, [], [['title' => 'B']]);
        $blocks = $this->open()['blocks'];
        $blocks[0]['items'][0]['link_url'] = 'vbscript:x';
        $blocks[1]['items'][0]['icon'] = '../x';

        $this->assertRefused($blocks, "b{$columns->id}.items.i{$columns->items[0]->id}.link_url");
        $this->assertRefused($blocks, "b{$steps->id}.items.i{$steps->items[0]->id}.icon");
    }

    public function test_ids_of_other_pages_editions_and_blocks_are_refused(): void
    {
        $mine = $this->block(BlockType::Facts, [], [['title' => 'Mijn']]);
        $second = $this->block(BlockType::Facts, [], [['title' => 'Tweede']]);
        $about = $this->block(BlockType::Facts, [], [['title' => 'Over']], BlockPage::About);
        $other = $this->block(BlockType::Facts, [], [['title' => 'Ander']], event: Event::factory()->create());
        $blocks = $this->open()['blocks'];

        foreach ([$about->id, $other->id, (string) $mine->id, -1, [1]] as $id) {
            $changed = $blocks;
            $changed[0]['id'] = $id;
            $changed[0]['key'] = 'n-1';
            $this->assertRefused($changed, 'n-1.type');
        }

        foreach ([$second->items[0]->id, $about->items[0]->id, $other->items[0]->id, 'x'] as $id) {
            $changed = $blocks;
            $changed[0]['items'][0]['id'] = $id;
            $this->assertRefused($changed, "b{$mine->id}.items.count");
        }

        // The same row twice, and another type for an existing block.
        $this->assertRefused([...$blocks, ['key' => 'n-2'] + $blocks[0]], 'n-2.type');
        $changed = $blocks;
        $changed[0]['type'] = 'steps';
        $this->assertRefused($changed, "b{$mine->id}.type");

        $this->assertSame('Ander', $other->fresh()->items[0]->title);
    }

    public function test_a_block_that_no_longer_exists_comes_back_as_a_new_one(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'Blijft']);
        $blocks = $this->open()['blocks'];
        $blocks[] = $this->newBlock(BlockType::TextImage, ['key' => 'b999', 'id' => 999, 'title' => 'Teruggehaald', 'items' => []]);

        $this->change(fn () => $blocks)->assertOk();

        $this->assertNotSame(999, EventBlock::query()->where('title', 'Teruggehaald')->sole()->id);
    }

    public function test_types_must_fit_the_page_and_its_limits(): void
    {
        $hero = $this->block(BlockType::Hero, ['title' => 'Nacht']);
        $this->block(BlockType::Sponsors);
        $blocks = $this->open()['blocks'];

        $this->assertRefused([...$blocks, $this->newBlock(BlockType::ContactForm, ['key' => 'n-1'])], 'n-1.type');
        $this->assertRefused([...$blocks, $this->newBlock(BlockType::Sponsors, ['key' => 'n-1'])], 'n-1.type');
        $this->assertRefused([...$blocks, ['key' => 'n-1', 'type' => 'iframe']], 'n-1.type');
        $this->assertRefused([...$blocks, $this->newBlock(BlockType::Facts, ['key' => 'n-1', 'items' => array_map(fn () => $this->newItem(), range(1, 9))])], 'n-1.items.count');
        // The hero stays first, visible and on the page.
        $this->assertRefused([$blocks[1], $blocks[0]], "b{$hero->id}.type");
        $this->assertRefused([['visible' => false] + $blocks[0], $blocks[1]], "b{$hero->id}.type");
        $this->assertRefused([$blocks[1]], 'blocks');
    }

    public function test_the_payload_is_limited_and_must_be_readable(): void
    {
        $revision = $this->open()['revision'];

        $this->save($revision, array_map(fn () => $this->newBlock(BlockType::TextImage), range(1, 101)))->assertStatus(422)->assertJsonValidationErrors('blocks');
        $this->save($revision, [$this->newBlock(BlockType::TextImage, ['body' => str_repeat('a', 2_000_000)])])->assertStatus(422)->assertJsonValidationErrors('blocks');
        $this->save($revision, ['x' => $this->newBlock(BlockType::TextImage)])->assertStatus(422)->assertJsonValidationErrors('blocks');
        $this->save($revision, ['geen blok'])->assertStatus(422)->assertJsonValidationErrors('blocks');
        $this->save($revision, [$this->newBlock(BlockType::TextImage, ['key' => 'a.b'])])->assertStatus(422)->assertJsonValidationErrors('blocks');
        $this->save($revision, [$this->newBlock(BlockType::TextImage, ['key' => '"><script>'])])->assertStatus(422)->assertJsonValidationErrors('blocks');
        $this->call('PUT', $this->url('draft'), server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: '{nee')
            ->assertStatus(422)->assertJsonValidationErrors(['revision', 'blocks']);
        $this->putJson($this->url('draft'), ['revision' => 'x', 'blocks' => []])->assertStatus(422)->assertJsonValidationErrors('revision');
        $this->postJson($this->url('publish'), [])->assertStatus(422)->assertJsonValidationErrors('revision');
    }

    public function test_a_draft_may_be_incomplete_but_publishing_may_not(): void
    {
        $hero = $this->block(BlockType::Hero, ['title' => 'Nacht']);
        $facts = $this->block(BlockType::Facts, [], [['title' => 'A']]);
        $columns = $this->block(BlockType::Columns, [], [['title' => 'K']]);
        $cta = $this->block(BlockType::CallToAction, ['title' => 'Kom'], [['title' => 'Druk', 'body' => 'Heel druk']]);
        $config = $this->open();
        $blocks = $config['blocks'];
        $blocks[0]['title'] = '';
        $blocks[0]['button_label'] = 'Knop zonder link';
        $blocks[1]['items'][0]['title'] = null;
        $blocks[1]['items'][] = $this->newItem(['key' => 'n-empty']);
        $blocks[2]['items'][0]['link_url'] = '/contact';
        $blocks[3]['items'][0]['body'] = '   ';

        $revision = $this->save($config['revision'], $blocks)->assertOk()->json('revision');

        $this->publish($revision)->assertStatus(422)->assertJsonValidationErrors([
            "b{$hero->id}.title",
            "b{$hero->id}.button_url",
            "b{$facts->id}.items.i{$facts->items[0]->id}.title",
            "b{$columns->id}.items.i{$columns->items[0]->id}.link_label",
            "b{$cta->id}.items.i{$cta->items[0]->id}.body",
        ])->assertJsonMissingValidationErrors("b{$facts->id}.items.n-empty.title");

        $this->assertSame('Nacht', $hero->fresh()->title);
        $this->assertSame('A', $facts->items()->sole()->title);
        $this->assertTrue($this->draft()->hasDraft());
    }

    public function test_publishing_leaves_out_empty_new_items_and_an_emptied_call_to_action_text(): void
    {
        $this->block(BlockType::Facts, [], [['title' => 'A']]);
        $this->block(BlockType::CallToAction, ['title' => 'Kom'], [['title' => 'Druk', 'body' => 'Heel druk']]);

        $this->change(function (array $blocks): array {
            $blocks[0]['items'][] = $this->newItem();
            $blocks[1]['items'][0]['title'] = '';
            $blocks[1]['items'][0]['body'] = '';

            return $blocks;
        })->assertOk()->assertJsonCount(1, 'blocks.0.items')->assertJsonCount(0, 'blocks.1.items');
    }

    public function test_publishing_checks_the_draft_again(): void
    {
        $this->block();
        $config = $this->open();
        $revision = $this->save($config['revision'], $config['blocks'])->json('revision');
        $draft = $this->draft();
        $content = $draft->content;
        $content['blocks'][0]['button_url'] = 'javascript:alert(1)';
        $draft->update(['content' => $content]);

        $this->publish($revision)->assertStatus(422);
        $this->assertNull(EventBlock::sole()->button_url);
    }

    public function test_a_fixed_block_cannot_be_hidden_doubled_removed_or_put_elsewhere(): void
    {
        // No type is fixed yet; pretend that the contact form is.
        $this->app->instance(FixedBlocks::class, new class extends FixedBlocks
        {
            public function isFixed(BlockType $type): bool
            {
                return $type === BlockType::ContactForm;
            }
        });
        $form = $this->block(BlockType::ContactForm, ['title' => 'Contact'], page: BlockPage::Contact);
        $text = $this->block(BlockType::TextImage, ['title' => 'T'], page: BlockPage::Contact);
        $config = $this->open(BlockPage::Contact);
        $blocks = $config['blocks'];

        $this->assertSame([true, false], array_column($blocks, 'fixed'));
        $this->assertTrue(array_column($config['types'], null, 'type')['contact-form']['fixed']);
        $this->assertRefused([$blocks[1]], 'blocks', BlockPage::Contact);
        $this->assertRefused([['visible' => false] + $blocks[0], $blocks[1]], "b{$form->id}.type", BlockPage::Contact);
        $this->assertRefused([...$blocks, $this->newBlock(BlockType::ContactForm, ['key' => 'n-1'])], 'n-1.type', BlockPage::Contact);
        $this->assertRefused([$this->newBlock(BlockType::ContactForm, ['key' => 'n-1'])], 'n-1.type');

        // It can be moved and its words changed.
        $this->change(fn (array $blocks) => [$blocks[1], ['title' => 'Bericht'] + $blocks[0]], BlockPage::Contact)->assertOk();
        $this->assertSame([$text->id, $form->id], EventBlock::query()->ordered()->pluck('id')->all());

        // The simple form keeps it too.
        $this->get(route('panel.pages.index', [$this->event, 'contact']))
            ->assertSee('Hoort vast bij deze pagina.')
            ->assertDontSee('delete-block-'.$form->id, false)
            ->assertDontSee(route('panel.blocks.visibility', [$this->event, $form]), false);
        $this->delete(route('panel.blocks.destroy', [$this->event, $form]))->assertSessionHas('error');
        $this->post(route('panel.blocks.visibility', [$this->event, $form]), ['visible' => 0])->assertSessionHas('error');
        $this->assertTrue($form->fresh()->is_visible);
    }
}
