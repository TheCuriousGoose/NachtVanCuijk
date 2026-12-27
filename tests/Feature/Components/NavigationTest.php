<?php

namespace Tests\Feature\Components;

class NavigationTest extends ComponentTestCase
{
    public function test_home_is_only_offered_in_the_small_screen_menu_and_signing_up_stands_outside_it(): void
    {
        $html = $this->render('<x-public.nav />');

        $this->assertSame(
            ['Home', 'Over ons', 'Competities', 'Make-A-Wish', 'Contact', 'Inschrijven'],
            $this->texts('//a[contains(concat(" ", @class, " "), " public-nav__link ")]', $html),
        );
        $this->assertSame(['Inschrijven'], $this->texts('//a[@class="public-nav__link public-nav__link--cta"]', $html));
        $this->assertXpathCount(1, '//li[@class="public-nav__item public-nav__item--mobile-only"]/a[@href="'.route('home').'"]', $html);
        $this->assertXpathCount(1, '//li[contains(@class, "public-nav__item--mobile-only")]', $html);
        // The action is not hidden behind the menu button.
        $this->assertXpathCount(0, '//nav//a[@href="'.route('signup.create').'"]', $html);
        $this->assertXpathCount(1, '//a[@class="public-nav__logo"][@href="'.route('home').'"]/img[@width][@height]', $html);
    }

    public function test_menu_toggle_is_an_accessible_button_without_inline_handlers(): void
    {
        $html = $this->render('<x-public.nav />');

        $this->assertXpathCount(1, '//button[@type="button"][@data-nav-toggle][@aria-expanded="false"][@aria-controls="public-nav-menu"][@aria-label="Menu"]', $html);
        $this->assertXpathCount(3, '//button/span[@class="public-nav__bar"]', $html);
        $this->assertXpathCount(1, '//nav[@id="public-nav-menu"][@data-nav-menu][@data-open-class="public-nav__menu--open"]', $html);
        $this->assertXpathCount(0, '//@onclick', $html);
    }

    public function test_active_page_is_marked(): void
    {
        $this->onRoute('about');
        $html = $this->render('<x-public.nav />');

        $this->assertXpathCount(1, '//a[@aria-current="page"]', $html);
        $this->assertXpathCount(1, '//a[@aria-current="page"][@href="'.route('about').'"]', $html);
    }

    public function test_sub_routes_keep_their_section_active(): void
    {
        $this->onRoute('signup.confirmation');
        $html = $this->render('<x-public.nav />');

        $this->assertXpathCount(1, '//a[@aria-current="page"][@href="'.route('signup.create').'"]', $html);
    }

    public function test_footer_has_social_links_and_terms(): void
    {
        $html = $this->render('<x-public.footer />');

        $this->assertSame(
            ['Instagram', 'Discord', 'Facebook'],
            $this->texts('//a[contains(@class, "public-footer__link--social")][@target="_blank"][@rel="noopener noreferrer"]', $html),
        );
        $this->assertXpathCount(1, '//a[@class="public-footer__link"][@href="'.route('terms').'"]', $html);
        $this->assertStringContainsString('Copyright &copy; Nacht Van Cuijk', $html);
    }
}
