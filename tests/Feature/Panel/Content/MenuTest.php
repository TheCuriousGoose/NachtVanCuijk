<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Models\Event;
use App\Models\MenuColumn;
use App\Models\MenuItem;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use App\Support\Settings\MenuLink;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

/** Menu en footer: what the panel changes and what every page of the website then shows. */
class MenuTest extends PanelTestCase
{
    private const TOP = '//nav[@id="public-nav-menu"]//a';

    private const FOOTER = '//footer//ul/li/a';

    private const CTA = '//header//a[contains(@class, "public-nav__link--cta")]';

    private function page(string $url = '/'): DOMXPath
    {
        // A request of its own: the menu is read once per request.
        $this->app->forgetScopedInstances();
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$this->get($url)->assertOk()->getContent());
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    /** @return list<string> */
    private function texts(string $query, string $url = '/'): array
    {
        return array_map(fn ($node) => trim($node->textContent), iterator_to_array($this->page($url)->query($query), false));
    }

    private function header(string $label): MenuItem
    {
        return MenuItem::query()->where('menu', MenuItem::HEADER)->where('label', $label)->sole();
    }

    private function column(int $number): MenuColumn
    {
        return MenuColumn::query()->orderBy('position')->get()[$number - 1];
    }

    private function addLink(array $data)
    {
        return $this->post(route('panel.menu.store'), $data + ['menu' => 'header', 'label' => 'Nieuw', 'target' => 'page:terms', 'address' => '']);
    }

    public function test_the_site_starts_with_the_menu_and_footer_it_had(): void
    {
        $this->assertSame(['Home', 'Over ons', 'Competities', 'Make-A-Wish', 'Contact'], $this->texts(self::TOP));
        $this->assertSame(['Inschrijven'], $this->texts(self::CTA));
        $this->assertSame(
            ['Over ons', 'Inschrijven', 'Competities', 'Make-A-Wish', 'Contact', 'Instagram', 'Discord', 'Facebook', 'Algemene voorwaarden'],
            $this->texts(self::FOOTER),
        );
        $this->assertSame(['Copyright © Nacht Van Cuijk'], $this->texts('//p[@class="public-footer__copyright"]'));
        $this->assertSame([], $this->texts('//h2[@class="public-footer__heading"]'));
        $this->assertSame([route('about')], $this->texts(self::TOP.'[@aria-current="page"]/@href', '/about'));
    }

    public function test_filling_the_menu_again_adds_nothing(): void
    {
        $count = MenuItem::count();
        $migration = require database_path('migrations/2026_12_27_000440_fill_menu.php');

        $migration->up();

        $this->assertSame($count, MenuItem::count());
    }

    public function test_links_on_top_can_be_added_renamed_ordered_hidden_and_removed(): void
    {
        $this->actingAs($this->panelUser());

        $this->addLink(['label' => 'Regels', 'target' => 'page:terms'])->assertRedirect(route('panel.menu.index'));
        $this->assertSame(['Home', 'Over ons', 'Competities', 'Make-A-Wish', 'Contact', 'Regels'], $this->texts(self::TOP));

        $item = $this->header('Regels');
        $this->put(route('panel.menu.update', $item), ['label' => 'Voorwaarden', 'target' => 'custom', 'address' => '/terms'])->assertSessionHasNoErrors();
        $this->post(route('panel.menu.move', $item), ['direction' => 'up']);
        $this->assertSame(['Home', 'Over ons', 'Competities', 'Make-A-Wish', 'Voorwaarden', 'Contact'], $this->texts(self::TOP));

        $this->post(route('panel.menu.visibility', $item), ['visible' => '0']);
        $this->assertNotContains('Voorwaarden', $this->texts(self::TOP));
        $this->get(route('panel.menu.index'))->assertSee('Voorwaarden')->assertSee('Verborgen');

        $this->delete(route('panel.menu.destroy', $item));
        $this->assertModelMissing($item);
    }

    public function test_moving_past_the_end_changes_nothing(): void
    {
        $this->actingAs($this->panelUser());

        $this->post(route('panel.menu.move', $this->header('Home')), ['direction' => 'up']);
        $this->post(route('panel.menu.move', $this->header('Contact')), ['direction' => 'down']);

        $this->assertSame(['Home', 'Over ons', 'Competities', 'Make-A-Wish', 'Contact'], $this->texts(self::TOP));
    }

    /** The button of the list that holds the focus, outside the confirm dialogs. */
    private function focused(): string
    {
        // A kept controller would keep the menu it read for an earlier request of this test.
        app('router')->getRoutes()->getByName('panel.menu.index')->flushController();
        $focused = $this->page(route('panel.menu.index'))->query('//main//*[@autofocus][not(ancestor::dialog)]');
        $this->assertSame(1, $focused->length);

        return $focused->item(0)->getAttribute('aria-label') ?: trim($focused->item(0)->textContent);
    }

    public function test_after_an_action_the_screen_returns_to_the_same_row(): void
    {
        $this->actingAs($this->panelUser());
        $item = $this->header('Over ons');

        $this->post(route('panel.menu.move', $item), ['direction' => 'down']);
        $this->assertSame('Omlaag: Over ons', $this->focused());

        // At the end of the list the other button takes over.
        $this->post(route('panel.menu.move', $item), ['direction' => 'down']);
        $this->post(route('panel.menu.move', $item), ['direction' => 'down']);
        $this->post(route('panel.menu.move', $item), ['direction' => 'down']);
        $this->assertSame('Omhoog: Over ons', $this->focused());

        $this->post(route('panel.menu.visibility', $item), ['visible' => '0']);
        $this->get(route('panel.menu.index'))->assertSee('<span class="menu-editor__done" id="menu-done" role="status">Over ons is verborgen.</span>', false);

        $next = $this->header('Contact');
        $this->post(route('panel.menu.move', $next), ['direction' => 'down']);
        $this->delete(route('panel.menu.destroy', $next));
        $this->assertStringStartsWith('Bewerken: ', $this->focused());
    }

    public function test_the_menu_and_a_column_have_a_maximum(): void
    {
        $this->actingAs($this->panelUser());

        foreach (range(1, SiteMenu::HEADER_MAX - 5) as $number) {
            $this->addLink(['label' => "Extra {$number}"])->assertSessionHas('success');
        }
        $this->addLink(['label' => 'Te veel'])->assertSessionHas('error');
        $this->get(route('panel.menu.index'))->assertSee('Het menu is vol')->assertDontSee('>Te veel<', false);
        $this->assertSame(SiteMenu::HEADER_MAX, MenuItem::query()->where('menu', 'header')->count());

        foreach (range(1, SiteMenu::COLUMN_LINKS_MAX - 5) as $number) {
            $this->addLink(['menu' => 'footer', 'column' => $this->column(1)->id])->assertSessionHas('success');
        }
        $this->addLink(['menu' => 'footer', 'column' => $this->column(1)->id])->assertSessionHas('error');
    }

    public function test_the_button_can_be_changed_and_switched_off(): void
    {
        $this->actingAs($this->panelUser());

        $this->assertSame([route('signup.create')], $this->texts(self::CTA.'[@aria-current="page"]/@href', '/signup'));
        // Closing the signup leaves the button, as before: the page itself says it is closed.
        Event::factory()->active()->create(['signups_open' => false]);
        $this->assertSame(['Inschrijven'], $this->texts(self::CTA));

        $this->put(route('panel.menu.button'), ['enabled' => '1', 'label' => 'Doe mee', 'target' => '{discord}'])->assertSessionHasNoErrors();
        $this->assertSame(['Doe mee'], $this->texts(self::CTA));
        $this->assertSame(['https://discord.gg/3zhYPS3gZM'], $this->texts(self::CTA.'[@target="_blank"]/@href'));

        $this->put(route('panel.menu.button'), ['label' => 'Doe mee', 'target' => 'page:signup'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->texts(self::CTA));
        $this->get(route('panel.menu.index'))->assertOk();
    }

    public function test_footer_columns_have_a_heading_and_can_be_added_and_removed(): void
    {
        $this->actingAs($this->panelUser());

        $this->put(route('panel.menu.columns.update', $this->column(2)), ['heading' => 'Volg ons'])->assertSessionHasNoErrors();
        $this->assertSame(['Volg ons'], $this->texts('//h2[@class="public-footer__heading"]'));

        $this->post(route('panel.menu.columns.store'))->assertSessionHas('success');
        $this->post(route('panel.menu.columns.store'))->assertSessionHas('error');
        $this->assertSame(3, MenuColumn::count());
        // Without a link there is nothing to show.
        $this->assertSame(2, $this->page()->query('//footer//ul')->length);

        $this->addLink(['menu' => 'footer', 'column' => $this->column(3)->id, 'label' => 'Over de nacht', 'target' => 'page:about']);
        $this->assertContains('Over de nacht', $this->texts(self::FOOTER));

        $second = $this->column(2);
        $this->delete(route('panel.menu.columns.destroy', $second))->assertSessionHas('success');
        $this->assertModelMissing($second);
        $this->assertSame(0, MenuItem::query()->where('menu_column_id', $second->id)->count());
        $this->assertNotContains('Discord', $this->texts(self::FOOTER));
    }

    public function test_the_text_at_the_bottom(): void
    {
        $this->actingAs($this->panelUser());

        $this->put(route('panel.menu.copyright'), ['copyright' => '<b>Van ons</b> 2027'])->assertSessionHasNoErrors();
        $this->assertSame(['<b>Van ons</b> 2027'], $this->texts('//p[@class="public-footer__copyright"]'));

        $this->put(route('panel.menu.copyright'), ['copyright' => ''])->assertSessionHasNoErrors();
        $this->assertSame([], $this->texts('//p[@class="public-footer__copyright"]'));
    }

    public function test_links_that_lead_nowhere_are_left_out_and_flagged(): void
    {
        $this->actingAs($this->panelUser());
        $this->header('Contact')->update(['link' => 'page:weg']);
        $this->header('Competities')->update(['link' => '/bestaat-niet']);
        app(SiteSettings::class)->save(['instagram_url' => '']);

        $this->assertSame(['Home', 'Over ons', 'Make-A-Wish'], $this->texts(self::TOP));
        $this->assertNotContains('Instagram', $this->texts(self::FOOTER));
        $this->app->forgetScopedInstances();
        $this->get(route('panel.menu.index'))
            ->assertOk()
            ->assertSee('Niet te zien')
            ->assertSee('Deze pagina bestaat niet')
            ->assertSee('Niet ingevuld bij Instellingen');
    }

    public function test_an_empty_menu_still_gives_a_page(): void
    {
        MenuItem::query()->delete();
        MenuColumn::query()->delete();
        app(SiteSettings::class)->save(['header_button_enabled' => '0', 'footer_copyright' => '']);

        $page = $this->page();

        foreach (['//nav[@id="public-nav-menu"]', '//button[@data-nav-toggle]', '//footer//ul', self::CTA] as $gone) {
            $this->assertSame(0, $page->query($gone)->length, $gone);
        }
        $this->assertSame(1, $page->query('//a[@class="public-nav__logo"]')->length);
        $this->assertSame(1, $page->query('//footer//address')->length);
    }

    public function test_the_built_in_menu_shows_when_the_tables_cannot_be_read(): void
    {
        Schema::drop('menu_items');

        $this->assertSame(['Home', 'Over ons', 'Competities', 'Make-A-Wish', 'Contact'], $this->texts(self::TOP));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function refused(): array
    {
        return [
            'no label' => [['label' => ''], 'label'],
            'a long label' => [['label' => str_repeat('a', 31)], 'label'],
            'not in the list' => [['target' => 'page:weg'], 'target'],
            'nothing typed' => [['target' => 'custom', 'address' => ''], 'address'],
            'a script' => [['target' => 'custom', 'address' => 'javascript:alert(1)'], 'address'],
            'another site without a scheme' => [['target' => 'custom', 'address' => '//evil.test'], 'address'],
            'no https' => [['target' => 'custom', 'address' => 'http://example.com'], 'address'],
            'a page that is not there' => [['target' => 'custom', 'address' => '/bestaat-niet'], 'address'],
            'a footer link without a column' => [['menu' => 'footer'], 'column'],
            'another menu' => [['menu' => 'side'], 'menu'],
        ];
    }

    #[DataProvider('refused')]
    public function test_it_refuses(array $data, string $field): void
    {
        $this->actingAs($this->panelUser());
        $count = MenuItem::count();

        $this->addLink($data)->assertSessionHasErrors($field);

        $this->assertSame($count, MenuItem::count());
    }

    public function test_own_paths_and_https_addresses_are_accepted_and_escaped(): void
    {
        $this->actingAs($this->panelUser());

        $this->addLink(['label' => '<i>Foto\'s</i>', 'target' => 'custom', 'address' => 'https://example.com/?a=1&b="2"']);
        $this->addLink(['label' => 'Logo', 'target' => 'custom', 'address' => '/images/logo.png'])->assertSessionHasNoErrors();

        $this->assertContains('Logo', $this->texts(self::TOP));
        $this->get('/')->assertDontSee('<i>Foto', false);
        $this->get(route('panel.menu.index'))->assertDontSee('<i>Foto', false);
        $this->get(route('panel.menu.edit', $this->header('Logo')))->assertSee('value="/images/logo.png"', false);
        $this->get(route('panel.menu.create', ['column' => $this->column(1)->id]))->assertSee('name="column"', false);
        $this->get(route('panel.menu.create', ['column' => 999]))->assertNotFound();
    }

    public function test_one_list_of_pages_for_menus_and_link_suggestions(): void
    {
        $this->assertSame(['/about', '/signup', '/competitions', '/make-a-wish', '/contact', '/terms'], BlockPage::linkPaths());

        foreach (BlockPage::linkable() as $page) {
            $this->assertNotNull(MenuLink::resolve('page:'.$page->value), $page->value);
        }
    }
}
