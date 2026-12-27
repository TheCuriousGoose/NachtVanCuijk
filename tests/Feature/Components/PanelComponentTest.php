<?php

namespace Tests\Feature\Components;

use Illuminate\Pagination\LengthAwarePaginator;

class PanelComponentTest extends ComponentTestCase
{
    public function test_nav_has_links_external_links_and_post_logout(): void
    {
        session()->put('_token', 'token-123');
        $this->onRoute('panel.signups.index');

        $html = $this->render('<x-panel.nav />');

        $this->assertSame(
            ['Home', 'Aan de deur', 'Inschrijvingen', 'Berichten', 'Competities', 'Edities', "Pagina's", 'Menu en footer', 'Klaslokalen', 'Games', 'Sponsors', 'Tijdlijn', 'Mailings', 'Instellingen', 'Naar NVC Website', 'Naar Email'],
            $this->texts('//a[@class="panel-nav__link"]', $html),
        );
        $this->assertXpathCount(1, '//a[@aria-current="page"][@href="'.route('panel.signups.index').'"]', $html);
        $this->assertXpathCount(1, '//a[@aria-current="page"]', $html);
        $this->assertXpathCount(1, '//a[@href="https://mail.denachtvancuijk.nl/SOGo/"][@target="_blank"]', $html);
        $this->assertXpathCount(1, '//a[@href="'.route('home').'"][@target="_blank"]', $html);
        $this->assertXpathCount(1, '//form[@method="POST"][@action="'.route('panel.logout').'"]/input[@name="_token"][@value="token-123"]', $html);
        $this->assertXpathCount(1, '//form/button[@type="submit"][@class="panel-nav__link"][.="Uitloggen"]', $html);
        $this->assertXpathCount(1, '//button[@data-nav-toggle][@aria-expanded="false"][@aria-controls="panel-nav-menu"]', $html);
        $this->assertXpathCount(2, '//div[@class="panel-nav__group"]/a', $html);
        $this->assertXpathCount(1, '//div[@class="panel-nav__group"]/form', $html);
        $this->assertXpathCount(1, '//nav[@id="panel-nav-menu"][@data-nav-menu][@data-open-class="panel-nav__menu--open"]', $html);
    }

    public function test_page_header_and_placeholder(): void
    {
        $header = $this->render('<x-panel.page-header title="Aan<meldingen>" />');

        $this->assertSame(['Aan<meldingen>'], $this->texts('//div[@class="panel-page-header"]/h1', $header));
        $this->assertXpathCount(0, '//div[@class="panel-page-header__actions"]', $header);
        $this->assertXpathCount(1, '//div[@class="panel-page-header__actions"]/a', $this->render('<x-panel.page-header title="t"><a href="#">x</a></x-panel.page-header>'));
    }

    public function test_table_renders_headers_rows_and_empty_state(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-panel.table label="Lijst" :headers="['Id', ['label' => 'Email', 'class' => 'panel-table__heading--wide']]">
                <tr class="panel-table__row"><td class="panel-table__cell">1</td><td class="panel-table__cell">a@b.nl</td></tr>
            </x-panel.table>
        BLADE);

        $this->assertSame(['Id', 'Email'], $this->texts('//table[@class="panel-table__table"]/thead/tr/th[@scope="col"]', $html));
        $this->assertXpathCount(1, '//th[@class="panel-table__heading panel-table__heading--wide"]', $html);
        $this->assertXpathCount(1, '//tbody/tr', $html);
        $this->assertXpathCount(1, '//div[@class="panel-table__scroll"][@role="region"][@aria-label="Lijst"][@tabindex="0"]', $html);
        $this->assertXpathCount(0, '//nav', $html);
        $this->assertXpathCount(0, '//p[@class="panel-table__count"]', $html);

        $empty = $this->render('<x-panel.table :headers="[\'a\', \'b\']" empty="Niets">  </x-panel.table>');

        $this->assertSame(['Niets'], $this->texts('//tbody/tr/td[@colspan="2"]', $empty));
    }

    public function test_table_can_stack_rows_on_small_screens(): void
    {
        $html = $this->render('<x-panel.table stack :headers="[\'a\']" />');

        $this->assertXpathCount(1, '//div[@class="panel-table panel-table--stack"]', $html);
        $this->assertXpathCount(1, '//thead[@class="panel-table__head panel-table__head--stack"]', $html);
        $this->assertXpathCount(1, '//tbody[@class="panel-table__body panel-table__body--stack"]', $html);
    }

    public function test_table_pagination_keeps_the_filters(): void
    {
        request()->query->set('visitor', '1');
        $paginator = new LengthAwarePaginator(range(1, 25), 60, 25, 2, ['path' => '/panel/signups']);

        $html = $this->render('<x-panel.table :headers="[\'a\']" :paginator="$paginator"><tr><td>x</td></tr></x-panel.table>', compact('paginator'));

        $this->assertXpathCount(1, '//nav[@class="pagination"]/a[@rel="prev"][@href="/panel/signups?visitor=1&page=1"]', $html);
        $this->assertXpathCount(1, '//nav[@class="pagination"]/a[@rel="next"][@href="/panel/signups?visitor=1&page=3"]', $html);
        $this->assertSame(['Pagina 2 van 3'], $this->texts('//span[@aria-current="page"]', $html));
        $this->assertSame(['60 resultaten'], $this->texts('//p[@class="panel-table__count"]', $html));
    }

    public function test_filter_select_keeps_the_query_value(): void
    {
        request()->query->set('present', '0');

        $html = $this->render('<x-panel.filter-select name="present" label="Aanwezigheid:" :options="[\'1\' => \'Aanwezig\', \'0\' => \'Afwezig\']" />');

        $this->assertXpathCount(1, '//label[@for="present-filter"]', $html);
        $this->assertSame(['Alles', 'Aanwezig', 'Afwezig'], $this->texts('//select[@name="present"]/option', $html));
        $this->assertXpathCount(1, '//option[@selected]', $html);
        $this->assertXpathCount(1, '//option[@value="0"][@selected]', $html);
        $this->assertXpathCount(1, '//select[@class="panel-filter-select__select panel-filter-select__select--active"]', $html);
        $this->assertXpathCount(1, '//label[@class="panel-filter-select__label panel-filter-select__label--active"]', $html);
    }

    public function test_filter_select_ignores_array_query_values(): void
    {
        request()->query->set('visitor', ['x']);

        $html = $this->render('<x-panel.filter-select name="visitor" label="Bezoeker:" :options="[\'1\' => \'Ja\']" />');

        $this->assertXpathCount(0, '//option[@selected]', $html);
        $this->assertXpathCount(1, '//select[@class="panel-filter-select__select"]', $html);
    }

    public function test_nav_keeps_the_section_active_on_sub_pages(): void
    {
        foreach ([
            'panel.events.edit' => 'panel.events.index', 'panel.classrooms.create' => 'panel.classrooms.index',
            'panel.games.edit' => 'panel.games.index', 'panel.users.edit' => 'panel.settings.general',
        ] as $current => $item) {
            $this->onRoute($current);
            $html = $this->render('<x-panel.nav />');

            $this->assertXpathCount(1, '//a[@aria-current="page"]', $html);
            $this->assertXpathCount(1, '//a[@aria-current="page"][@href="'.route($item).'"]', $html);
        }
    }

    public function test_confirm_opens_a_dialog_without_javascript_and_submits_a_form(): void
    {
        session()->put('_token', 'token-123');

        $html = $this->render(
            '<x-panel.confirm id="delete-1" action="/panel/events/1" method="DELETE" title="Weg?" label="Verwijderen" danger><p>{{ $name }}</p></x-panel.confirm>',
            ['name' => '<Editie>'],
        );

        $this->assertXpathCount(1, '//div[@class="panel-confirm"]/button[@type="button"][@popovertarget="delete-1"]', $html);
        $this->assertXpathCount(1, '//dialog[@id="delete-1"][@popover][@aria-labelledby="delete-1-title"]/h2[@id="delete-1-title"][.="Weg?"]', $html);
        $this->assertXpathCount(1, '//dialog/form[@method="POST"][@action="/panel/events/1"]/input[@name="_method"][@value="DELETE"]', $html);
        $this->assertXpathCount(1, '//dialog/form/input[@name="_token"][@value="token-123"]', $html);
        $this->assertXpathCount(1, '//dialog/form/button[@type="button"][@popovertargetaction="hide"][@autofocus]', $html);
        $this->assertXpathCount(1, '//dialog/form/button[@type="submit"][@class="button button--danger button--small"][.="Verwijderen"]', $html);
        $this->assertStringContainsString('&lt;Editie&gt;', $html);
        $this->assertStringNotContainsString('onclick', $html);

        $post = $this->render('<x-panel.confirm id="a" action="/x" title="t" label="Maak actief" confirm="Ja" />');

        $this->assertXpathCount(0, '//input[@name="_method"]', $post);
        $this->assertXpathCount(1, '//button[@type="submit"][@class="button button--small"][.="Ja"]', $post);
    }

    public function test_nav_is_grouped(): void
    {
        $html = $this->render('<x-panel.nav />');

        $this->assertSame(['Deelnemers', 'Organisatie', 'Beheer'], $this->texts('//p[@class="panel-nav__heading"]', $html));
        $this->assertXpathCount(3, '//div[@class="panel-nav__section"][@role="group"][@aria-labelledby]', $html);
    }

    public function test_badge_tones(): void
    {
        $this->assertXpathCount(1, '//span[@class="panel-badge panel-badge--neutral"]', $this->render('<x-panel.badge>Nee</x-panel.badge>'));

        $html = $this->render('<x-panel.badge tone="success">{{ $text }}</x-panel.badge>', ['text' => '<Ja>']);

        $this->assertXpathCount(1, '//span[@class="panel-badge panel-badge--success"][.="<Ja>"]', $html);
    }

    public function test_toggle_carries_url_field_and_label(): void
    {
        $html = $this->render(
            '<x-panel.toggle url="/panel/signups/3" field="is_present" :label="$label" checked />',
            ['label' => 'Aanwezig: "Jan"'],
        );

        $this->assertXpathCount(1, '//input[@type="checkbox"][@data-toggle-url="/panel/signups/3"][@data-toggle-field="is_present"][@aria-label=\'Aanwezig: "Jan"\'][@checked]', $html);
        $this->assertXpathCount(1, '//span[@class="panel-toggle__status"][@data-toggle-status][@role="alert"][not(node())]', $html);
        $this->assertXpathCount(0, '//input[@checked]', $this->render('<x-panel.toggle url="/x" field="f" label="l" :checked="false" />'));
    }

    public function test_confirm_trigger_can_look_dangerous(): void
    {
        $html = $this->render('<x-panel.confirm id="d" action="/x" method="DELETE" title="T" label="Verwijderen" trigger="danger small" danger />');

        $this->assertXpathCount(1, '//button[@popovertarget="d"][not(@popovertargetaction)][contains(@class, "button--danger")]', $html);
    }

    public function test_the_layout_has_a_skip_link_and_a_place_for_messages_to_be_read_aloud(): void
    {
        $html = $this->render('<x-layouts.panel title="Test">x</x-layouts.panel>');

        $this->assertXpathCount(1, '//body/a[@class="panel-layout__skip"][@href="#content"]', $html);
        $this->assertXpathCount(1, '//main[@id="content"][@tabindex="-1"]', $html);
        $this->assertXpathCount(1, '//p[@role="status"][@data-live]', $html);
    }
}
