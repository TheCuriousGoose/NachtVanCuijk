<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockIcon;
use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\User;
use App\Services\Content\PageBlocks;
use App\Support\Content\DefaultBlocks;
use Illuminate\Support\Facades\DB;

/** Opening, autosaving, publishing and discarding a draft. */
class DraftFlowTest extends EditorTestCase
{
    public function test_opening_gives_the_published_blocks_and_what_the_screen_needs(): void
    {
        $hero = $this->block(BlockType::Hero, ['title' => 'Nacht op {datum}', 'image_path' => 'images/home/hero-900.jpg', 'image_focus' => 'top']);
        $facts = $this->block(BlockType::Facts, ['is_visible' => false], [['title' => '2009', 'body' => 'start']]);

        $config = $this->open();

        $this->assertSame(false, $config['hasDraft']);
        $this->assertSame(true, $config['isActive']);
        $this->assertSame(['b'.$hero->id, 'b'.$facts->id], array_column($config['blocks'], 'key'));
        $this->assertSame('Nacht op {datum}', $config['blocks'][0]['title']);
        $this->assertSame(['path' => 'images/home/hero-900.jpg', 'url' => asset('images/home/hero-900.jpg'), 'alt' => null, 'focus' => 'top'], $config['blocks'][0]['image']);
        $this->assertSame(false, $config['blocks'][1]['visible']);
        $this->assertSame(false, $config['blocks'][1]['fixed']);
        $this->assertSame('i'.$facts->items[0]->id, $config['blocks'][1]['items'][0]['key']);
        $this->assertSame(array_column(array_map(fn (BlockPage $page) => [$page->value], BlockPage::cases()), 0), array_keys($config['urls']['pages']));
        $this->assertContains(['token' => '{datum}', 'value' => '5 maart 2027', 'label' => 'de datum'], $config['placeholders']);
        $this->assertCount(count(BlockType::cases()), $config['types']);
        $this->assertCount(count(BlockIcon::cases()), $config['icons']);
        $types = array_column($config['types'], null, 'type');
        $this->assertSame([1, true], [$types['hero']['max'], $types['hero']['allowed']]);
        $this->assertFalse($types['contact-form']['allowed']);
        $this->assertNull($types['facts']['source']);
        $this->assertNotEmpty($types['sponsors']['source']['links']);
    }

    public function test_autosave_does_not_change_the_published_page(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'Gepubliceerd']);
        $config = $this->open();
        $blocks = $config['blocks'];
        $blocks[0]['title'] = 'Alleen in het concept';

        $this->save($config['revision'], $blocks)->assertOk()
            ->assertJsonPath('revision', $config['revision'] + 1)
            ->assertJsonStructure(['revision', 'savedAt']);

        $this->assertSame('Gepubliceerd', EventBlock::sole()->title);
        $this->get('/')->assertSee('Gepubliceerd')->assertDontSee('Alleen in het concept');
        $this->get(route('panel.pages.preview', [$this->event, 'home']))->assertSee('Gepubliceerd');
        $this->get(route('panel.pages.preview', [$this->event, 'home', 'concept' => 1]))->assertSee('Alleen in het concept')->assertDontSee('data-editor', false);

        $again = $this->open();
        $this->assertSame([true, 'Alleen in het concept', $config['revision'] + 1], [$again['hasDraft'], $again['blocks'][0]['title'], $again['revision']]);
        $this->assertSame($this->user->id, $this->draft()->updated_by);
    }

    public function test_publishing_writes_the_draft_and_keeps_the_ids(): void
    {
        $first = $this->block(BlockType::TextImage, ['title' => 'Eerste', 'body' => "Regel\r\n\r\nNog een"]);
        $facts = $this->block(BlockType::Facts, [], [['title' => 'A'], ['title' => 'B']]);
        $gone = $this->block(BlockType::TextImage, ['title' => 'Weg']);
        $untouched = $first->updated_at;
        $this->travel(1)->minutes();
        [$a, $b] = $facts->items->pluck('id')->all();

        $response = $this->change(function (array $blocks): array {
            [$first, $facts] = $blocks;
            // Swap the blocks and the items, drop one item and the last block, add new ones.
            $facts['items'] = [$facts['items'][1], $this->newItem(['title' => 'C', 'body' => 'c'])];
            $facts['visible'] = false;

            return [$facts, $first, $this->newBlock(BlockType::Steps, ['title' => 'Stappen', 'items' => [$this->newItem(['title' => 'Een', 'icon' => 'friet'])]])];
        })->assertOk();

        $response->assertJsonPath('message', 'De pagina op de website is bijgewerkt.')
            ->assertJsonPath('blocks.0.key', 'b'.$facts->id)
            ->assertJsonPath('blocks.0.items.0.id', $b)
            ->assertJsonPath('blocks.1.id', $first->id);

        $blocks = EventBlock::query()->ordered()->get();
        $this->assertSame([$facts->id, $first->id], [$blocks[0]->id, $blocks[1]->id]);
        $this->assertSame([1, 2, 3], $blocks->pluck('position')->all());
        $this->assertSame(BlockType::Steps, $blocks[2]->type);
        $this->assertSame(BlockIcon::Fries, $blocks[2]->items[0]->icon);
        $this->assertFalse($blocks[0]->is_visible);
        $this->assertSame([$b, 'B', 'C'], [$blocks[0]->items[0]->id, ...$blocks[0]->items->pluck('title')->all()]);
        $this->assertNull(EventBlock::find($gone->id));
        $this->assertNull(EventBlockItem::find($a));
        // Untouched text is exactly what it was.
        $this->assertSame("Regel\r\n\r\nNog een", $blocks[1]->body);

        $this->assertFalse($this->draft()->hasDraft());
        $config = $this->open();
        $this->assertSame([false, $response->json('revision')], [$config['hasDraft'], $config['revision']]);
    }

    public function test_publishing_unchanged_blocks_writes_nothing(): void
    {
        foreach (BlockPage::cases() as $page) {
            app(PageBlocks::class)->createDefaults($this->event, [$page]);
        }
        $before = $this->snapshot();
        $this->travel(1)->minutes();

        foreach (BlockPage::cases() as $page) {
            $this->change(fn (array $blocks) => $blocks, $page)->assertOk();
        }

        $this->assertEquals($before, $this->snapshot());
        $this->assertNotEmpty(DefaultBlocks::for(BlockPage::Home));
    }

    public function test_opening_an_empty_form_page_gives_it_the_standard_blocks_and_a_long_text_survives(): void
    {
        foreach ([BlockPage::Signup, BlockPage::Terms] as $page) {
            $config = $this->open($page);
            $this->assertCount(1, $config['blocks']);
            $body = $config['blocks'][0]['body'];

            $this->change(function (array $blocks): array {
                $blocks[0]['title'] = 'Nieuw';

                return $blocks;
            }, $page)->assertOk();

            $block = EventBlock::query()->where('page', $page->value)->sole();
            $this->assertSame(['Nieuw', $body], [$block->title, $block->body]);
        }

        $this->assertStringContainsString("\\\n1.2. ", str_replace("\r\n", "\n", EventBlock::query()->where('page', 'terms')->sole()->body));
    }

    public function test_publishing_without_a_draft_changes_nothing(): void
    {
        $this->block();
        $config = $this->open();

        $this->publish($config['revision'])->assertOk()
            ->assertJsonPath('revision', $config['revision'])
            ->assertJsonPath('message', 'Er was niets te wijzigen.');
    }

    public function test_publishing_an_edition_that_is_not_active_says_so(): void
    {
        $this->event->update(['is_active' => false]);
        $this->block();

        $this->change(fn (array $blocks) => $blocks)->assertOk()
            ->assertJsonPath('message', 'Opgeslagen. Deze editie staat nog niet op de website.');
    }

    public function test_discarding_returns_to_the_published_page(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'Gepubliceerd']);
        $config = $this->open();
        $blocks = $config['blocks'];
        $blocks[0]['title'] = 'Concept';
        $revision = $this->save($config['revision'], $blocks)->json('revision');

        $this->discard($revision)->assertOk()
            ->assertJsonPath('revision', $revision + 1)
            ->assertJsonPath('blocks.0.title', 'Gepubliceerd');

        $this->assertFalse($this->draft()->hasDraft());
        // An editor that still has the old draft cannot bring it back.
        $this->save($revision, $blocks)->assertStatus(409)->assertJsonPath('reason', 'draft');
    }

    public function test_a_second_editor_cannot_overwrite_the_first(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'Start']);
        $first = $this->open();
        $second = $this->open();
        $blocks = $first['blocks'];
        $blocks[0]['title'] = 'Van de eerste';
        $this->save($first['revision'], $blocks)->assertOk();

        $this->actingAs(User::factory()->create());
        $blocks[0]['title'] = 'Van de tweede';

        foreach ([$this->save($second['revision'], $blocks), $this->publish($second['revision']), $this->discard($second['revision'])] as $response) {
            $response->assertStatus(409)->assertJsonPath('reason', 'draft')->assertJsonStructure(['message']);
        }

        $this->assertSame('Van de eerste', $this->draft()->blocks()[0]['title']);
        $this->assertSame('Start', EventBlock::sole()->title);
    }

    public function test_a_save_that_is_sent_again_after_a_lost_answer_is_accepted(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'Start']);
        $config = $this->open();
        $blocks = $config['blocks'];
        $blocks[0]['title'] = 'Nieuw';
        $revision = $this->save($config['revision'], $blocks)->json('revision');

        $this->save($config['revision'], $blocks)->assertOk()->assertJsonPath('revision', $revision);
        // Other words with the old revision are a conflict.
        $blocks[0]['title'] = 'Anders';
        $this->save($config['revision'], $blocks)->assertStatus(409);
    }

    public function test_a_page_changed_elsewhere_is_not_overwritten(): void
    {
        $block = $this->block(BlockType::TextImage, ['title' => 'Start']);
        $config = $this->open();
        // Changed through the simple form before the editor saved anything.
        $block->update(['title' => 'Via het formulier']);

        $this->save($config['revision'], $config['blocks'])->assertStatus(409)->assertJsonPath('reason', 'live');
        $this->assertFalse($this->draft()->hasDraft());

        $config = $this->open();
        $revision = $this->save($config['revision'], $config['blocks'])->assertOk()->json('revision');
        app(PageBlocks::class)->duplicate($block);

        $this->save($revision, $config['blocks'])->assertStatus(409)->assertJsonPath('reason', 'live');
        $this->publish($revision)->assertStatus(409)->assertJsonPath('reason', 'live');
        $this->assertSame(2, EventBlock::count());
        $this->assertTrue($this->open()['liveChanged']);
        // Discarding is the way out.
        $this->discard($revision)->assertOk()->assertJsonCount(2, 'blocks');
    }

    public function test_drafts_are_per_page_and_edition(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'Home']);
        $this->block(BlockType::TextImage, ['title' => 'Over'], page: BlockPage::About);
        $home = $this->open();
        $about = $this->open(BlockPage::About);
        $this->save($home['revision'], $home['blocks'])->assertOk();

        $this->save($about['revision'], $about['blocks'], BlockPage::About)->assertOk();
        $this->assertSame(2, DB::table('event_page_drafts')->count());

        $next = Event::factory()->create();
        app(PageBlocks::class)->copy($this->event, $next);
        // A new edition gets what is published, not the drafts.
        $this->assertSame(0, DB::table('event_page_drafts')->where('event_id', $next->id)->count());
    }

    public function test_guests_cannot_reach_the_editor(): void
    {
        auth()->logout();

        $this->get($this->url())->assertRedirect(route('panel.login'));
        $this->get($this->url('document'))->assertRedirect(route('panel.login'));
        $this->putJson($this->url('draft'), ['revision' => 0, 'blocks' => []])->assertUnauthorized();
        $this->postJson($this->url('render'), ['blocks' => []])->assertUnauthorized();
        $this->postJson($this->url('photos'))->assertUnauthorized();
        $this->postJson($this->url('publish'), ['revision' => 0])->assertUnauthorized();
        $this->deleteJson($this->url('draft'), ['revision' => 0])->assertUnauthorized();
        $this->assertSame(0, DB::table('event_page_drafts')->count());
    }

    public function test_unknown_editions_and_pages_are_not_found(): void
    {
        $this->get('/panel/edities/999/paginas/home/bewerken')->assertNotFound();
        $this->get("/panel/edities/{$this->event->id}/paginas/nergens/bewerken")->assertNotFound();
    }

    public function test_the_pages_screen_leads_to_the_editor_and_warns_about_a_draft(): void
    {
        $block = $this->block();
        $warning = 'een concept uit de editor';

        $this->get(route('panel.pages.index', $this->event))
            ->assertSee(route('panel.editor.show', [$this->event, 'home']))
            ->assertSee('Eenvoudig formulier')
            ->assertDontSee($warning);

        $config = $this->open();
        $this->save($config['revision'], $config['blocks']);

        $this->get(route('panel.pages.index', $this->event))->assertSee($warning);
        $this->get(route('panel.blocks.edit', [$this->event, $block]))->assertSee($warning);
    }

    /** @return array<string, mixed> everything that is published */
    private function snapshot(): array
    {
        return [
            'blocks' => DB::table('event_blocks')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'items' => DB::table('event_block_items')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }
}
