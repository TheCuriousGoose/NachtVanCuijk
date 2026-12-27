<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockType;
use App\Enums\StandardPage;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\MenuItem;
use App\Models\Page;
use App\Services\Content\BlockService;
use App\Services\Content\PageDraftService;
use App\Services\Content\PageService;
use App\Services\Images\ImageUploadService;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use App\Support\Content\PageSlugGenerator;
use App\Support\Settings\MenuLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class CustomPageTest extends PanelTestCase
{
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs($this->panelUser());
        $this->event = Event::factory()->active()->create(['starts_at' => '2027-03-05 17:00']);
        app(BlockService::class)->createDefaults($this->event);
    }

    /** A request of its own: pages and menu are read once per request. */
    private function visit(string $url): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->get($url);
    }

    private function make(string $title, array $data = []): Page
    {
        $this->app->forgetScopedInstances();
        $before = Page::query()->pluck('id')->all();
        $this->post(route('panel.pages.store', $this->event), ['title' => $title] + $data)->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();

        return Page::query()->whereNotIn('id', $before)->sole();
    }

    private function fill(Page $page, string $text = 'Kom op tijd.'): EventBlock
    {
        $block = EventBlock::create([
            'event_id' => $this->event->id, 'page' => $page, 'type' => BlockType::LongText,
            'title' => 'Regels', 'body' => $text, 'position' => 1,
        ]);
        $this->app->forgetScopedInstances();

        return $block;
    }

    private function editor(Page $page): string
    {
        return "/panel/events/{$this->event->id}/pages/{$page->key()}/editor";
    }

    public function test_guests_cannot_manage_pages(): void
    {
        $page = $this->make('Huisregels');
        auth()->logout();

        foreach ([
            ['get', 'panel.pages.create', []],
            ['post', 'panel.pages.store', []],
            ['get', 'panel.pages.edit', [$page->key()]],
            ['put', 'panel.pages.update', [$page->key()]],
            ['post', 'panel.pages.duplicate', [$page->key()]],
            ['post', 'panel.pages.visibility', [$page->key()]],
            ['delete', 'panel.pages.trash', [$page->key()]],
            ['post', 'panel.pages.restore', [$page->key()]],
            ['delete', 'panel.pages.destroy', [$page->key()]],
        ] as [$method, $name, $parameters]) {
            $this->{$method}(route($name, [$this->event, ...$parameters]))->assertRedirect(route('panel.login'));
        }

        $this->assertNull($page->fresh()->trashed_at);
    }

    public function test_a_new_page_opens_in_the_editor_and_is_not_on_the_website_yet(): void
    {
        $this->get(route('panel.pages.create', $this->event))->assertOk()->assertSee('name="title"', false)->assertSee('Zet in het menu');

        $response = $this->post(route('panel.pages.store', $this->event), ['title' => '  Huisregels  ', 'menu' => '1']);
        $page = Page::query()->where('slug', 'huisregels')->sole();
        $response->assertRedirect(route('panel.editor.show', [$this->event, $page->key()]));

        $this->assertStringStartsWith('p-', $page->key());
        $this->assertLessThanOrEqual(32, strlen($page->key()));
        $this->app->forgetScopedInstances();
        $this->get(route('panel.editor.show', [$this->event, $page->key()]))->assertOk()->assertSee('Huisregels');
        $this->visit(route('panel.pages.index', $this->event))->assertSee('/huisregels')->assertSee('Nog niet op de website');

        $this->visit('/huisregels')->assertNotFound();
        $this->visit('/')->assertDontSee('href="'.url('huisregels').'"', false);
        $this->visit('/sitemap.xml')->assertDontSee('huisregels');
        $this->assertSame('Deze pagina staat niet op de website', MenuLink::problem('page:'.$page->key()));
    }

    public function test_publishing_from_the_editor_puts_the_page_on_the_website(): void
    {
        $page = $this->make('Huisregels', ['menu' => '1']);
        $base = $this->editor($page);
        $config = $this->get($base)->assertOk()->viewData('config');
        $this->assertFalse($config['heroFixed']);
        $this->assertArrayHasKey($page->key(), $config['urls']['pages']);
        $this->assertContains('/huisregels', $config['linkSuggestions']);

        $block = ['key' => 'n-a', 'id' => null, 'type' => BlockType::LongText->value, 'visible' => true, 'title' => 'Regels van {editie}',
            'body' => 'Niet rennen.', 'button_label' => null, 'button_url' => null, 'image' => null, 'items' => []];
        $revision = $this->putJson("{$base}/draft", ['revision' => $config['revision'], 'blocks' => [$block]])->assertOk()->json('revision');

        $this->visit('/huisregels')->assertNotFound();
        $this->get(route('panel.pages.preview', [$this->event, $page->key(), 'draft' => 1]))->assertOk()->assertSee('Niet rennen.');

        $this->postJson("{$base}/publish", ['revision' => $revision])->assertOk();

        $this->visit('/huisregels')->assertOk()
            ->assertSee('Niet rennen.')
            ->assertSee('<title>Huisregels - Nacht Van Cuijk</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('huisregels').'">', false);
        $this->visit('/')->assertSee('href="'.url('huisregels').'"', false);
        $this->visit('/sitemap.xml')->assertSee('<loc>'.url('huisregels').'</loc>', false);
    }

    public function test_a_custom_page_takes_every_block_except_the_forms(): void
    {
        $page = $this->make('Huisregels');

        foreach ([BlockType::ContactForm, BlockType::SignupForm, BlockType::CompetitionForm, BlockType::ConfirmationSummary] as $type) {
            $this->assertFalse($type->allowedOn($page), $type->value);
        }

        foreach ([BlockType::Hero, BlockType::LongText, BlockType::Sponsors, BlockType::Timeline, BlockType::Places] as $type) {
            $this->assertTrue($type->allowedOn($page), $type->value);
        }
    }

    public function test_the_opening_photo_of_a_custom_page_can_be_removed_again(): void
    {
        $page = $this->make('Huisregels');
        EventBlock::create(['event_id' => $this->event->id, 'page' => $page, 'type' => BlockType::Hero, 'title' => 'Regels', 'position' => 1]);
        $config = $this->get($this->editor($page))->viewData('config');

        $this->putJson($this->editor($page).'/draft', ['revision' => $config['revision'], 'blocks' => []])->assertOk();
    }

    public function test_a_slug_comes_from_the_title_and_is_never_used_twice(): void
    {
        $slug = fn (string $title, array $data = []) => $this->make($title, $data)->getAttributeValue('slug');

        $this->assertSame('een-ander-zaal-2', $slug('Één & ander: zaal 2!'));
        $this->assertSame('pagina', $slug('★★★'));
        $this->assertSame('huisregels', $slug('Huisregels'));
        $this->assertSame('huisregels-2', $slug('Huisregels'));
        $this->assertSame('huisregels-3', $slug('Huisregels', ['slug' => 'huisregels']));
        $this->assertSame('contact-2', $slug('Contact', ['slug' => 'contact']));
        $this->assertSame('zelf-gekozen', $slug('Iets', ['slug' => '/Zelf-Gekozen/']));
    }

    /** @return array<string, array{string}> */
    public static function takenSlugs(): array
    {
        $slugs = [
            'panel', 'signup', 'about', 'competitions', 'make-a-wish', 'contact', 'terms', 'unsubscribe',
            'images', 'build', 'storage', 'up', 'index', 'over-ons', 'inschrijven', 'f1-hotlaps', 'een adres', 'a/b', 'a.php', '-a', 'a--b',
        ];

        return array_combine($slugs, array_map(fn (string $slug) => [$slug], $slugs));
    }

    #[DataProvider('takenSlugs')]
    public function test_it_refuses_a_slug_the_website_uses(string $slug): void
    {
        $this->post(route('panel.pages.store', $this->event), ['title' => 'Anders', 'slug' => $slug])->assertSessionHasErrors('slug');
        $this->assertSame(0, Page::query()->where('title', 'Anders')->count());
    }

    public function test_every_address_of_the_website_is_reserved(): void
    {
        $reserved = PageSlugGenerator::reserved();

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $first = explode('/', $route->uri())[0];

            if (! $route->isFallback && $first !== '' && ! str_contains($first, '{')) {
                $this->assertContains(mb_strtolower($first), $reserved, $route->uri());
            }
        }

        foreach (scandir(public_path()) as $file) {
            $this->assertContains(mb_strtolower($file), $reserved);
        }
    }

    public function test_the_panel_stays_reachable_beside_the_custom_pages(): void
    {
        $this->get('/panel')->assertOk();
        $this->visit('/bestaat-niet')->assertNotFound();
    }

    public function test_a_changed_slug_redirects_and_links_to_it_follow(): void
    {
        $page = $this->make('Regels');
        $this->fill($page);
        $home = EventBlock::create([
            'event_id' => $this->event->id, 'page' => StandardPage::Home, 'type' => BlockType::TextImage, 'position' => 99,
            'body' => 'Lees [de regels](/regels#tijd), niet [/regels](https://example.com/regels) of [dit](/regelsboek).',
            'button_label' => 'Regels', 'button_url' => '/regels?taal=nl',
        ]);
        app(SiteMenu::class)->add('Regels', '/regels', null);
        $drafts = app(PageDraftService::class);
        $draft = $drafts->open($this->event, StandardPage::Home);
        $drafts->save($this->event, StandardPage::Home, $draft['revision'], $draft['blocks'], null);

        $rename = function (string $slug) use ($page): void {
            $this->app->forgetScopedInstances();
            $this->put(route('panel.pages.update', [$this->event, $page->key()]), ['title' => 'Regels', 'slug' => $slug, 'visible' => '1'])
                ->assertSessionHasNoErrors();
        };
        $rename('huisregels');

        $home->refresh();
        $this->assertSame('/huisregels?taal=nl', $home->button_url);
        $this->assertSame('Lees [de regels](/huisregels#tijd), niet [/regels](https://example.com/regels) of [dit](/regelsboek).', $home->body);
        $this->assertSame('/huisregels', MenuItem::query()->where('label', 'Regels')->sole()->link);
        $this->app->forgetScopedInstances();
        $opened = app(PageDraftService::class)->open($this->event, StandardPage::Home);
        $this->assertFalse($opened['liveChanged']);
        $this->assertContains('/huisregels?taal=nl', array_column($opened['blocks'], 'button_url'));
        $this->visit('/regels?bron=poster')->assertStatus(301)->assertRedirect(url('huisregels').'?bron=poster');

        $rename('zaalregels');
        $this->visit('/regels')->assertRedirect(url('zaalregels'));
        $this->visit('/huisregels')->assertRedirect(url('zaalregels'));

        $rename('regels');
        $this->visit('/regels')->assertOk()->assertSee('Kom op tijd.');
        $this->visit('/zaalregels')->assertRedirect(url('regels'));

        $other = $this->make('Iets nieuws', ['slug' => 'huisregels']);
        $this->fill($other, 'Nieuw verhaal.');
        $this->visit('/huisregels')->assertOk()->assertSee('Nieuw verhaal.');
    }

    public function test_a_standard_page_keeps_its_address_but_takes_another_title_and_description(): void
    {
        $this->get(route('panel.pages.edit', [$this->event, 'about']))->assertOk()
            ->assertSee('hoort vast bij de site')->assertDontSee('name="slug"', false);

        $this->put(route('panel.pages.update', [$this->event, 'about']), [
            'title' => 'Wie zijn wij', 'slug' => 'anders', 'description' => 'Alles over de nacht van {datum}.', 'visible' => '1',
        ])->assertSessionHasNoErrors();

        $this->visit('/about')->assertOk()
            ->assertSee('<title>Wie zijn wij - Nacht Van Cuijk</title>', false)
            ->assertSee('<meta name="description" content="Alles over de nacht van 5 maart 2027.">', false)
            ->assertSee('<meta property="og:description" content="Alles over de nacht van 5 maart 2027.">', false);
        $this->visit('/anders')->assertNotFound();
        $this->visit('/terms')->assertSee('<meta name="description" content="De algemene voorwaarden van de Nacht van Cuijk.">', false);
    }

    public function test_every_page_shares_the_share_image_and_only_the_home_page_the_event(): void
    {
        $this->visit('/')
            ->assertSee('<meta property="og:image" content="'.asset('images/share.jpg').'">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('application/ld+json', false)
            ->assertDontSee('fonts.googleapis.com', false);
        $this->visit('/about')->assertDontSee('application/ld+json', false);
        $this->get(route('panel.pages.preview', $this->event))->assertDontSee('application/ld+json', false);
        $this->get(route('panel.editor.show', [$this->event, 'home']))->assertDontSee('fonts.googleapis.com', false)->assertDontSee('fonts.gstatic.com', false);
    }

    public function test_hiding_takes_a_page_off_the_website_for_one_event(): void
    {
        $this->visit('/')->assertSee('href="'.route('about').'"', false);

        $this->post(route('panel.pages.visibility', [$this->event, 'about']), ['visible' => '0'])->assertSessionHas('success');
        $this->post(route('panel.pages.visibility', [$this->event, 'contact']), ['visible' => '0'])->assertSessionHas('success');

        $this->visit('/about')->assertNotFound();
        $this->app->forgetScopedInstances();
        $this->assertNotContains('Over ons', array_column(app(SiteMenu::class)->header(), 'label'));
        $this->visit('/sitemap.xml')->assertDontSee(route('about'))->assertSee(route('terms'));
        $this->visit('/contact')->assertNotFound();
        $this->app->forgetScopedInstances();
        $this->post(route('contact.store'), [])->assertNotFound();
        $this->visit(route('panel.pages.index', $this->event).'?filter=hidden')->assertSee('Over ons')->assertSee('Verborgen (2)');

        $this->assertFalse(app(PageService::class)->isHidden(StandardPage::About, Event::factory()->create()));

        $this->post(route('panel.pages.visibility', [$this->event, 'about']), ['visible' => '1']);
        $this->visit('/about')->assertOk();
    }

    public function test_some_standard_pages_cannot_be_hidden_copied_or_removed(): void
    {
        foreach (['home', 'signup', 'confirmation', 'terms'] as $key) {
            $this->post(route('panel.pages.visibility', [$this->event, $key]), ['visible' => '0'])->assertNotFound();
        }

        foreach (StandardPage::cases() as $page) {
            $this->post(route('panel.pages.duplicate', [$this->event, $page->value]))->assertNotFound();
            $this->delete(route('panel.pages.trash', [$this->event, $page->value]))->assertNotFound();
        }

        $this->visit('/terms')->assertOk();
    }

    public function test_each_event_has_its_own_content_and_a_copy_of_the_event_takes_it_along(): void
    {
        $page = $this->make('Huisregels');
        $this->fill($page, 'Regels van nu.');
        $this->post(route('panel.pages.visibility', [$this->event, 'about']), ['visible' => '0']);

        $next = Event::factory()->create();
        app(BlockService::class)->copy($this->event, $next);
        EventBlock::query()->where('event_id', $next->id)->where('page', $page->key())->update(['body' => 'Regels van straks.']);
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(PageService::class)->isHidden(StandardPage::About, $next));

        $this->visit('/huisregels')->assertSee('Regels van nu.')->assertDontSee('Regels van straks.');
        $next->activate();
        $this->visit('/huisregels')->assertSee('Regels van straks.');

        EventBlock::query()->where('event_id', $next->id)->where('page', $page->key())->get()->each->delete();
        $this->visit('/huisregels')->assertNotFound();
    }

    public function test_a_copy_of_a_page_starts_as_a_draft(): void
    {
        $page = $this->make('Huisregels');
        $this->fill($page, 'Niet rennen.');

        $this->post(route('panel.pages.duplicate', [$this->event, $page->key()]))->assertSessionHas('success');
        $this->app->forgetScopedInstances();
        $copy = Page::query()->where('slug', 'huisregels-kopie')->sole();
        $this->assertSame('Huisregels (kopie)', $copy->label());
        $this->visit('/huisregels-kopie')->assertNotFound();
        $this->get(route('panel.pages.preview', [$this->event, $copy->key(), 'draft' => 1]))->assertSee('Niet rennen.');

        $new = $this->make('Meer regels', ['start' => $page->key()]);
        $this->assertSame(['Niet rennen.'], app(PageDraftService::class)->current($this->event, $new)->pluck('body')->all());
        $this->post(route('panel.pages.store', $this->event), ['title' => 'Fout', 'start' => 'about'])->assertSessionHasErrors('start');
    }

    public function test_the_opening_photo_of_an_own_page_starts_with_its_title(): void
    {
        $page = $this->make('Huisregels');

        $this->assertSame('Huisregels', $this->get($this->editor($page))->viewData('config')['heroTitle']);
        $this->assertSame('Nacht van Cuijk', $this->get(route('panel.editor.show', [$this->event, 'about']))->viewData('config')['heroTitle']);
    }

    public function test_hiding_and_trashing_name_the_blocks_that_still_link_to_the_page(): void
    {
        $page = $this->make('Huisregels');
        $this->fill($page);
        $this->link('about', ['button_label' => 'Lees', 'button_url' => '/huisregels?x=1']);
        $this->link('contact', ['body' => 'Lees de [regels](/huisregels).']);
        $text = 'Let op: hier staat nog een link naar deze pagina: Over ons (Tekst met foto), Contact (Tekst met foto). Aan de teksten is niets veranderd.';

        $this->delete(route('panel.pages.trash', [$this->event, $page->key()]))->assertSessionHas('warning', $text);

        $this->get(route('panel.pages.index', $this->event))
            ->assertSee('Tekst met foto linkt naar Huisregels: deze pagina staat in de prullenbak');
        $this->assertSame('/huisregels?x=1', EventBlock::query()->where('button_label', 'Lees')->sole()->button_url);
    }

    public function test_the_list_flags_links_to_hidden_and_missing_pages(): void
    {
        $this->link('contact', ['button_label' => 'Over', 'button_url' => '/about']);
        $this->link('contact', ['button_label' => 'Weg', 'button_url' => '/bestaat-niet']);

        $this->post(route('panel.pages.visibility', [$this->event, 'about']), ['visible' => 0])
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'Contact (Tekst met foto)'));

        $this->get(route('panel.pages.index', $this->event))
            ->assertSee('Tekst met foto linkt naar Over ons: deze pagina staat niet op de website')
            ->assertSee('Tekst met foto linkt naar /bestaat-niet: deze pagina bestaat niet');
    }

    private function link(string $page, array $attributes): void
    {
        EventBlock::create(['event_id' => $this->event->id, 'page' => $page, 'type' => BlockType::TextImage, 'title' => 'Verwijzing', 'position' => 90] + $attributes);
        $this->app->forgetScopedInstances();
    }

    public function test_the_blocks_of_a_page_that_was_never_published_are_named_too(): void
    {
        $page = $this->make('Huisregels');
        $this->fill($page);
        $this->post(route('panel.pages.duplicate', [$this->event, $page->key()]));
        $this->app->forgetScopedInstances();
        $copy = Page::query()->where('slug', 'huisregels-kopie')->sole();

        $this->assertSame(['blocks' => 1, 'photos' => 0, 'links' => 0], app(PageService::class)->usage($copy));
    }

    public function test_the_trash_keeps_a_page_until_it_is_deleted_for_good(): void
    {
        $page = $this->make('Huisregels', ['menu' => '1', 'footer' => '1']);
        $block = $this->fill($page);
        $photo = app(ImageUploadService::class)->store(UploadedFile::fake()->image('foto.jpg', 800, 600), 'blocks');
        $block->update(['image_path' => $photo]);
        $this->assertSame(2, MenuItem::query()->where('link', 'page:'.$page->key())->count());

        $this->delete(route('panel.pages.trash', [$this->event, $page->key()]))->assertSessionHas('success');
        $this->visit('/huisregels')->assertNotFound();
        $this->visit('/')->assertDontSee('href="'.url('huisregels').'"', false);
        $this->assertSame('Deze pagina bestaat niet', MenuLink::problem('page:'.$page->key()));
        $this->get($this->editor($page))->assertNotFound();

        $this->visit(route('panel.pages.index', $this->event).'?filter=trash')->assertOk()
            ->assertSee('Prullenbak (1)')->assertSee('Huisregels')->assertSee('1 blok')->assertSee('1 foto')
            ->assertSee('2 links in het menu of de footer');

        $this->post(route('panel.pages.restore', [$this->event, $page->key()]))->assertSessionHas('success', 'Huisregels is teruggezet.');
        $this->visit('/huisregels')->assertOk();

        $this->delete(route('panel.pages.destroy', [$this->event, $page->key()]))->assertNotFound();
        $this->app->forgetScopedInstances();
        $this->delete(route('panel.pages.trash', [$this->event, $page->key()]));
        $this->app->forgetScopedInstances();
        $this->delete(route('panel.pages.destroy', [$this->event, $page->key()]))->assertStatus(302)->assertSessionHas('success');

        $this->assertNull($page->fresh());
        $this->assertSame(0, EventBlock::query()->where('page', $page->key())->count());
        $this->assertSame(0, MenuItem::query()->where('link', 'page:'.$page->key())->count());
        Storage::disk('public')->assertMissing(substr($photo, strlen('storage/')));
    }

    public function test_a_restored_page_gets_another_slug_when_its_own_was_taken(): void
    {
        $page = $this->make('Huisregels');
        app(PageService::class)->trash($page, null);
        $this->app->forgetScopedInstances();

        $this->assertSame('huisregels', $this->make('Huisregels')->getAttributeValue('slug'));

        $this->post(route('panel.pages.restore', [$this->event, $page->key()]))
            ->assertSessionHas('success', 'Huisregels is teruggezet op /huisregels-2, omdat /huisregels intussen van een andere pagina is.');
        $this->assertSame('huisregels-2', $page->fresh()->getAttributeValue('slug'));
    }

    public function test_the_list_filters_counts_and_searches(): void
    {
        $this->get(route('panel.pages.index', $this->event))->assertOk()
            ->assertSee('Alles (8)')->assertSee('Op de website (8)')->assertSee('Concepten (0)')->assertSee('Prullenbak (0)')
            ->assertDontSee('name="q"', false);

        foreach (['Aankomst', 'Parkeren', 'Slapen'] as $title) {
            $this->make($title);
        }

        $this->visit(route('panel.pages.index', $this->event))->assertSee('name="q"', false)->assertSee('Concepten (3)');
        $this->visit(route('panel.pages.index', [$this->event, 'filter' => 'drafts']))
            ->assertSee('/parkeren')->assertDontSee('<span class="page-list__address">/about</span>', false);
        $this->visit(route('panel.pages.index', [$this->event, 'q' => 'PARK']))->assertSee('/parkeren')->assertDontSee('/aankomst');
        $this->visit(route('panel.pages.index', [$this->event, 'q' => 'niets van dit']))->assertSee('Geen pagina gevonden.');
        $this->visit(route('panel.pages.index', [$this->event, 'filter' => ['x'], 'q' => ['y']]))->assertOk();
    }

    public function test_the_list_of_another_event_than_the_chosen_one_offers_to_switch(): void
    {
        $next = Event::factory()->create(['starts_at' => '2027-12-03 17:00']);
        $line = 'Overschakelen naar deze editie';

        $this->get(route('panel.pages.index', $this->event))->assertDontSee($line);
        $this->visit(route('panel.pages.index', $next))->assertSee($line);

        $this->post(route('panel.event-selection.update'), ['event' => $next->id, 'from' => 'panel.pages.index'])
            ->assertRedirect(route('panel.pages.index', $next));
        $this->visit(route('panel.pages.index', $next))->assertDontSee($line);
    }

    public function test_the_editor_names_saving_after_the_event(): void
    {
        $next = Event::factory()->create();

        $this->get(route('panel.editor.show', [$this->event, 'home']))->assertSee('Op de website zetten')->assertDontSee('Opslaan voor deze editie');
        $this->visit(route('panel.editor.show', [$next, 'home']))->assertSee('Opslaan voor deze editie')->assertDontSee('Op de website zetten');
    }

    public function test_the_header_button_is_switched_off_with_the_page_it_led_to(): void
    {
        $page = $this->make('Kaartjes');
        app(SiteSettings::class)->save(['header_button_link' => 'page:'.$page->key()]);
        app(PageService::class)->trash($page, null);
        app(PageService::class)->delete($page);
        $this->app->forgetScopedInstances();

        $this->assertSame('0', app(SiteSettings::class)->get('header_button_enabled'));
    }
}
