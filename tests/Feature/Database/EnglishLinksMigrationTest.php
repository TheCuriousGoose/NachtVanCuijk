<?php

namespace Tests\Feature\Database;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventPageDraft;
use App\Models\MenuItem;
use App\Services\Content\DraftBlocks;
use App\Services\Settings\SiteSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnglishLinksMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_BODY = "Lees [over ons](/over-ons), [schrijf in](/inschrijven?via=home \"Nu\"), [bevestiging](/inschrijven/bevestiging#top) of [elders](https://example.com/inschrijven).\n\n[regels]: /algemene-voorwaarden\n\nDe map /over-ons blijft gewone tekst, net als [iets](/inschrijven-lang).";

    private const NEW_BODY = "Lees [over ons](/about), [schrijf in](/signup?via=home \"Nu\"), [bevestiging](/signup/confirmation#top) of [elders](https://example.com/inschrijven).\n\n[regels]: /terms\n\nDe map /over-ons blijft gewone tekst, net als [iets](/inschrijven-lang).";

    public function test_stored_links_to_the_dutch_addresses_become_english_and_back(): void
    {
        $event = Event::factory()->create();
        $block = $event->blocks()->create([
            'page' => BlockPage::Home, 'type' => BlockType::Steps, 'position' => 1,
            'body' => self::OLD_BODY, 'button_label' => 'Doe mee', 'button_url' => '/competities',
        ]);
        $item = $block->items()->create(['position' => 1, 'title' => 'Stap', 'body' => '[x](/over-ons)', 'link_url' => '/inschrijven#tickets']);
        $outside = $block->items()->create(['position' => 2, 'title' => 'Buiten', 'link_url' => 'https://example.com/over-ons']);
        $menu = MenuItem::query()->create(['menu' => 'header', 'label' => 'Regels', 'link' => '/algemene-voorwaarden', 'position' => 90]);
        app(SiteSettings::class)->save(['header_button_link' => '/inschrijven']);

        $blocks = app(DraftBlocks::class);
        $draft = EventPageDraft::create(['event_id' => $event->id, 'page' => BlockPage::Home, 'revision' => 3, 'content' => [
            'blocks' => $blocks->fromModels($event->pageBlocks(BlockPage::Home)->get()),
            'base' => $blocks->fingerprint($event->pageBlocks(BlockPage::Home)->get()),
        ]]);
        $stale = EventPageDraft::create(['event_id' => $event->id, 'page' => BlockPage::About, 'revision' => 1, 'content' => ['base' => 'changed elsewhere']]);

        $migration = $this->migration();
        $migration->up();

        $block->refresh();
        $this->assertSame([self::NEW_BODY, '/competitions'], [$block->body, $block->button_url]);
        $this->assertSame(['[x](/about)', '/signup#tickets'], [$item->fresh()->body, $item->fresh()->link_url]);
        $this->assertSame('https://example.com/over-ons', $outside->fresh()->link_url);
        $this->assertSame('/terms', $menu->fresh()->link);
        $this->assertDatabaseHas('settings', ['key' => 'header_button_link', 'value' => '/signup']);

        $draft->refresh();
        $this->assertSame([self::NEW_BODY, '/competitions', '/signup#tickets'], [
            $draft->blocks()[0]['body'], $draft->blocks()[0]['button_url'], $draft->blocks()[0]['items'][0]['link_url'],
        ]);
        // The draft was up to date with its page and still is, so publishing it is not a conflict.
        $this->assertSame($blocks->fingerprint($event->pageBlocks(BlockPage::Home)->get()), $draft->content['base']);
        $this->assertSame(3, $draft->revision);
        $this->assertSame('changed elsewhere', $stale->fresh()->content['base']);

        $migration->down();

        $block->refresh();
        $this->assertSame([self::OLD_BODY, '/competities'], [$block->body, $block->button_url]);
        $this->assertSame('/inschrijven#tickets', $item->fresh()->link_url);
        $this->assertSame('/algemene-voorwaarden', $menu->fresh()->link);
        $this->assertDatabaseHas('settings', ['key' => 'header_button_link', 'value' => '/inschrijven']);
        $this->assertSame('/competities', $draft->fresh()->blocks()[0]['button_url']);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_27_000600_rewrite_links_to_english_paths.php');
    }
}
