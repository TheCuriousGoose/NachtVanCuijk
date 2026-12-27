<?php

namespace Tests\Feature\Public;

use App\Enums\BlockType;
use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\Signup;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use App\Models\User;
use App\Services\Cache\PublicContentCache;
use App\Services\Content\BlockService;
use App\Services\Content\PageDraftService;
use App\Services\Content\PageService;
use App\Services\Events\EventService;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class PublicContentCacheTest extends PublicTestCase
{
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 12:00:00');
        $this->event = $this->currentEvent();
    }

    /** @return array<string, array{string}> */
    public static function stores(): array
    {
        return ['array' => ['array'], 'file' => ['file'], 'database' => ['database']];
    }

    private function useStore(string $store): void
    {
        config(['cache.default' => $store]);
        Cache::flush();
    }

    private function page(string $url = '/'): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    /** Warms the cache, writes, and reads the very next page. */
    private function assertShownAfter(Closure $write, string $text, string $url = '/'): void
    {
        $this->page($url);
        $this->assertStringNotContainsString($text, $this->page($url), "{$text} was there before the write.");

        $write();

        $this->assertStringContainsString($text, $this->page($url));
    }

    private function assertGoneAfter(Closure $write, string $text, string $url = '/'): void
    {
        $this->page($url);
        $this->assertStringContainsString($text, $this->page($url));

        $write();

        $this->assertStringNotContainsString($text, $this->page($url));
    }

    private function queriesFor(string $url): int
    {
        $this->page($url);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->page($url);
        DB::disableQueryLog();

        return count(array_filter(DB::getQueryLog(), fn (array $query) => preg_match('/["\[]cache/', $query['query']) !== 1));
    }

    private function block(BlockType $type, array $attributes = [], string $page = 'home'): EventBlock
    {
        return EventBlock::factory()->of($type)->create($attributes + ['event_id' => $this->event->id, 'page' => $page, 'position' => 20]);
    }

    private function panel(): static
    {
        return $this->actingAs(User::factory()->create());
    }

    #[DataProvider('stores')]
    public function test_a_second_visit_reads_the_content_from_the_cache(string $store): void
    {
        $this->useStore($store);

        // Free places and the signup count stay live.
        $this->assertSame(2, $this->queriesFor('/'));
        $this->assertSame(1, $this->queriesFor('/signup'));
        $this->assertSame(0, $this->queriesFor('/about'));
        $this->assertSame(0, $this->queriesFor('/competitions'));
    }

    #[DataProvider('stores')]
    public function test_settings_and_menu_writes_show_at_once(string $store): void
    {
        $this->useStore($store);
        $menu = app(SiteMenu::class);

        $this->assertShownAfter(fn () => app(SiteSettings::class)->save(['organisation_name' => 'Stichting Uilenwacht']), 'Stichting Uilenwacht');
        $this->assertShownAfter(fn () => $menu->add('Draaiboek', '/about', null), 'Draaiboek');

        $item = $menu->headerItems()->last();
        $this->assertShownAfter(fn () => app(SiteMenu::class)->update($item, ['label' => 'Spoorboekje']), 'Spoorboekje');
        $this->assertGoneAfter(fn () => app(SiteMenu::class)->update($item, ['is_visible' => false]), 'Spoorboekje');
        app(SiteMenu::class)->update($item, ['is_visible' => true]);
        $this->assertGoneAfter(fn () => app(SiteMenu::class)->delete($item), 'Spoorboekje');

        // The footer leaves out a column without links.
        $this->assertShownAfter(fn () => app(SiteMenu::class)->add('Opbouwen', '/about', app(SiteMenu::class)->addColumn('Vrijwilligers')), 'Vrijwilligers');
        $column = app(SiteMenu::class)->columns()->last();
        $this->assertShownAfter(fn () => app(SiteMenu::class)->renameColumn($column, 'Meehelpen'), 'Meehelpen');
        app(SiteMenu::class)->add('Ouderavond', '/about', $column);
        $this->assertGoneAfter(fn () => app(SiteMenu::class)->deleteColumn($column), 'Ouderavond');
    }

    #[DataProvider('stores')]
    public function test_moving_a_menu_link_shows_at_once(string $store): void
    {
        $this->useStore($store);
        app(SiteMenu::class)->add('Eerste link', '/about', null);
        $second = app(SiteMenu::class)->add('Tweede link', '/about', null);
        $order = fn (): array => [strpos($this->page(), 'Eerste link'), strpos($this->page(), 'Tweede link')];

        [$first, $last] = $order();
        $this->assertLessThan($last, $first);

        app(SiteMenu::class)->move($second, 'up');

        [$first, $last] = $order();
        $this->assertGreaterThan($last, $first);
    }

    #[DataProvider('stores')]
    public function test_block_writes_show_at_once(string $store): void
    {
        $this->useStore($store);
        $block = null;

        // A steps block without steps is left out.
        $this->assertShownAfter(function () use (&$block): void {
            $block = $this->block(BlockType::Steps, ['title' => 'Zo werkt de nacht']);
            $block->items()->create(['title' => 'Tas inpakken', 'position' => 0]);
        }, 'Zo werkt de nacht');
        $this->assertShownAfter(fn () => $block->items()->create(['title' => 'Slaapzak mee', 'position' => 1]), 'Slaapzak mee');
        $this->assertShownAfter(fn () => $block->items()->first()->update(['title' => 'Kussen mee']), 'Kussen mee');
        $this->assertGoneAfter(fn () => $block->items()->first()->delete(), 'Kussen mee');
        $this->assertGoneAfter(fn () => $block->update(['is_visible' => false]), 'Zo werkt de nacht');
        $this->assertShownAfter(fn () => $block->update(['is_visible' => true]), 'Zo werkt de nacht');
        $this->assertGoneAfter(fn () => $block->delete(), 'Zo werkt de nacht');
    }

    #[DataProvider('stores')]
    public function test_publishing_from_the_editor_shows_at_once(string $store): void
    {
        $this->useStore($store);
        $page = app(PageService::class)->find('home');
        $editor = app(PageDraftService::class);
        $opened = $editor->open($this->event, $page);
        $blocks = $opened['blocks'];
        $hero = array_search(BlockType::Hero->value, array_column($blocks, 'type'), true);
        $blocks[$hero]['title'] = 'Gepubliceerde kop';

        $this->page();
        $draft = $editor->save($this->event, $page, $opened['revision'], $blocks, null);
        $this->assertStringNotContainsString('Gepubliceerde kop', $this->page(), 'A draft is not public.');

        $editor->publish($this->event, $page, $draft->revision, null);

        $this->assertStringContainsString('Gepubliceerde kop', $this->page());
    }

    #[DataProvider('stores')]
    public function test_switching_and_changing_editions_shows_at_once(string $store): void
    {
        $this->useStore($store);
        $next = Event::factory()->create(['name' => 'Zomernacht', 'starts_at' => '2027-09-03 17:00:00']);
        app(BlockService::class)->createDefaults($next);
        $this->block(BlockType::TextImage, ['event_id' => $next->id, 'title' => 'Alleen in de zomer']);

        $this->assertShownAfter(fn () => $next->activate(), 'Alleen in de zomer');
        $this->assertShownAfter(fn () => $next->update(['starts_at' => '2027-09-17 17:00:00']), '17 september');

        $this->event->activate();
        $this->assertShownAfter(fn () => $next->activate(), 'Alleen in de zomer');
        $this->event->activate();
        $this->assertGoneAfter(fn () => $this->panel()->post("/panel/events/{$this->event->id}/close")->assertRedirect(), 'name="first_name"', '/signup');
        $this->assertShownAfter(fn () => $this->panel()->post("/panel/events/{$this->event->id}/open")->assertRedirect(), 'name="first_name"', '/signup');
    }

    #[DataProvider('stores')]
    public function test_deleting_an_edition_updates_the_public_list_of_editions(string $store): void
    {
        $this->useStore($store);
        $next = Event::factory()->create(['starts_at' => '2027-09-03 17:00:00']);
        $this->page();

        $before = app(PublicContentCache::class)->remember('probe', fn () => ['before']);
        app(EventService::class)->delete($next);
        app()->forgetScopedInstances();
        $cache = app(PublicContentCache::class);
        $cache->enable();

        $this->assertSame(['before'], $before);
        $this->assertNotContains($next->id, $cache->models('events', Event::query())->modelKeys());
    }

    #[DataProvider('stores')]
    public function test_game_writes_show_at_once(string $store): void
    {
        $this->useStore($store);
        $game = CompetitionGame::factory()->create(['title' => 'Trackmania']);
        $events = fn (): EventService => app(EventService::class);

        $this->assertShownAfter(fn () => $events()->update($this->event, [], [$game->id]), 'Trackmania', '/competitions');
        $this->assertShownAfter(fn () => $game->update(['title' => 'Minecraft']), 'Minecraft', '/competitions');
        $this->assertGoneAfter(fn () => $events()->update($this->event, [], []), 'Minecraft', '/competitions');
        $events()->update($this->event, [], [$game->id]);
        $this->assertGoneAfter(fn () => $game->delete(), 'Minecraft', '/competitions');
    }

    #[DataProvider('stores')]
    public function test_sponsor_and_timeline_writes_show_at_once(string $store): void
    {
        $this->useStore($store);
        $this->block(BlockType::Sponsors);
        $this->block(BlockType::Timeline, page: 'about');
        $sponsor = null;
        $item = null;

        $this->assertShownAfter(function () use (&$sponsor): void {
            $sponsor = Sponsor::factory()->create(['logo_path' => 'images/sponsors/avm.png', 'website_url' => 'https://voorbeeld.test/sponsor']);
        }, 'https://voorbeeld.test/sponsor');
        $this->assertShownAfter(fn () => $sponsor->update(['website_url' => 'https://voorbeeld.test/nieuw']), 'https://voorbeeld.test/nieuw');
        $this->assertGoneAfter(fn () => $sponsor->delete(), 'https://voorbeeld.test/nieuw');

        $this->assertShownAfter(function () use (&$item): void {
            $item = TimelineItem::factory()->create(['title' => 'Eerste editie ooit']);
        }, 'Eerste editie ooit', '/about');
        $this->assertShownAfter(fn () => $item->update(['title' => 'De allereerste nacht']), 'De allereerste nacht', '/about');
        $this->assertGoneAfter(fn () => $item->delete(), 'De allereerste nacht', '/about');
    }

    #[DataProvider('stores')]
    public function test_own_page_writes_show_at_once(string $store): void
    {
        $this->useStore($store);
        $pages = fn (): PageService => app(PageService::class);

        $this->get('/huisregels')->assertNotFound();
        $page = $pages()->create('Huisregels', null, null);
        $this->block(BlockType::TextImage, ['title' => 'Niet roken'], $page->key());
        $this->assertStringContainsString('Niet roken', $this->page('/huisregels'));

        $this->assertShownAfter(fn () => $pages()->update($page, ['title' => 'Onze regels', 'slug' => 'huisregels', 'description' => null], null), 'Onze regels', '/huisregels');

        $pages()->update($page, ['title' => 'Onze regels', 'slug' => 'regels', 'description' => null], null);
        $this->get('/huisregels')->assertRedirect('/regels');
        $this->page('/regels');

        $pages()->setHidden($this->event, $page, true);
        $this->get('/regels')->assertNotFound();
        $pages()->setHidden($this->event, $page, false);
        $this->page('/regels');

        $pages()->trash($page, null);
        $this->get('/regels')->assertNotFound();
        $slug = $pages()->restore($page, null);
        $this->page("/{$slug}");

        $pages()->trash($page, null);
        $pages()->delete($page);
        $this->get("/{$slug}")->assertNotFound();
    }

    #[DataProvider('stores')]
    public function test_hiding_a_standard_page_shows_at_once(string $store): void
    {
        $this->useStore($store);
        $about = app(PageService::class)->find('about');
        $this->page('/about');

        app(PageService::class)->setHidden($this->event, $about, true);
        $this->get('/about')->assertNotFound();

        app(PageService::class)->setHidden($this->event, $about, false);
        $this->page('/about');
    }

    #[DataProvider('stores')]
    public function test_free_places_and_the_signup_count_are_always_live(string $store): void
    {
        $this->useStore($store);
        $classroom = Classroom::factory()->create(['number' => 'B9.99', 'capacity' => 7]);
        $this->assertMatchesRegularExpression('/B9\.99.*?7 /s', $this->page('/signup'));

        // Around the models: nothing flushes.
        Signup::withoutEvents(fn () => Signup::factory()->count(3)->for($this->event)->create(['classroom_id' => $classroom->id]));

        $this->assertMatchesRegularExpression('/B9\.99.*?4 /s', $this->page('/signup'));
    }

    #[DataProvider('stores')]
    public function test_days_left_is_counted_on_every_request(string $store): void
    {
        $this->useStore($store);
        $days = (int) today()->diffInDays($this->event->starts_at->copy()->startOfDay());
        $this->assertStringContainsString("Nog {$days} dagen", $this->page());

        // Less than the cache time, over midnight.
        $this->travelTo('2027-01-10 23:58:00');
        $this->page();
        $this->travelTo('2027-01-11 00:02:00');

        $this->assertStringContainsString('Nog '.($days - 1).' dagen', $this->page());
    }

    #[DataProvider('stores')]
    public function test_a_change_made_in_the_database_shows_after_ten_minutes(string $store): void
    {
        $this->useStore($store);
        $this->page();
        DB::table('events')->where('id', $this->event->id)->update(['starts_at' => '2027-03-19 17:00:00']);

        $this->assertStringNotContainsString('19 maart', $this->page());

        $this->travel(11)->minutes();

        $this->assertStringContainsString('19 maart', $this->page());
    }

    #[DataProvider('stores')]
    public function test_the_panel_and_form_posts_never_read_the_cache(string $store): void
    {
        $this->useStore($store);
        $this->page('/signup');
        DB::table('events')->where('id', $this->event->id)->update(['signups_open' => false, 'name' => 'Rechtstreeks gewijzigd']);

        $this->panel()->get('/panel/events')->assertOk()->assertSee('Rechtstreeks gewijzigd');
        $this->panel()->get("/panel/events/{$this->event->id}/preview")->assertOk()->assertSee('Rechtstreeks gewijzigd');
        $this->post('/signup', $this->signupInput())->assertRedirect();
        $this->assertSame(0, Signup::query()->count());
    }

    #[DataProvider('stores')]
    public function test_rows_read_before_a_change_are_not_kept_for_after_it(string $store): void
    {
        $this->useStore($store);
        $cache = app(PublicContentCache::class);
        $cache->enable();

        // The change commits while the reader still holds the old rows.
        $cache->remember('race', function () use ($cache): array {
            $cache->flush();

            return ['old'];
        });

        $this->assertSame(['new'], $cache->remember('race', fn () => ['new']));
    }

    public function test_a_change_that_is_rolled_back_keeps_the_cache(): void
    {
        $cache = app(PublicContentCache::class);
        $cache->enable();
        $cache->remember('kept', fn () => ['old']);

        DB::beginTransaction();
        $cache->flush();
        DB::rollBack();

        $this->assertSame(['old'], $cache->remember('kept', fn () => ['new']));
    }

    public function test_a_change_in_a_transaction_counts_after_the_commit(): void
    {
        $cache = app(PublicContentCache::class);
        $cache->enable();
        $cache->remember('kept', fn () => ['old']);

        DB::transaction(function () use ($cache): void {
            $cache->flush();
            $this->assertSame(['old'], $cache->remember('kept', fn () => ['new']));
        });

        $this->assertSame(['new'], $cache->remember('kept', fn () => ['new']));
    }

    public function test_migrations_empty_the_cache(): void
    {
        $this->page();
        DB::table('events')->where('id', $this->event->id)->update(['starts_at' => '2027-03-19 17:00:00']);

        event(new MigrationsEnded('up'));

        $this->assertStringContainsString('19 maart', $this->page());
    }

    public function test_a_store_that_throws_does_not_break_the_site(): void
    {
        Cache::extend('broken', fn () => Cache::repository(new class extends ArrayStore
        {
            public function get($key): mixed
            {
                throw new RuntimeException('broken');
            }

            public function put($key, $value, $seconds): bool
            {
                throw new RuntimeException('broken');
            }

            public function forever($key, $value): bool
            {
                throw new RuntimeException('broken');
            }
        }));
        config(['cache.stores.broken' => ['driver' => 'broken'], 'cache.default' => 'broken']);

        foreach (['/', '/signup', '/competitions', '/about', '/sitemap.xml'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->assertShownAfter(fn () => app(SiteSettings::class)->save(['organisation_name' => 'Stichting Uilenwacht']), 'Stichting Uilenwacht');
    }

    public function test_a_database_store_without_its_table_does_not_break_the_site(): void
    {
        config(['cache.default' => 'database']);
        Schema::drop('cache');

        $this->assertShownAfter(fn () => app(SiteSettings::class)->save(['organisation_name' => 'Stichting Uilenwacht']), 'Stichting Uilenwacht');
    }
}
