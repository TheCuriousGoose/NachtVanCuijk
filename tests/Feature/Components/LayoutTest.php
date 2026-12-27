<?php

namespace Tests\Feature\Components;

class LayoutTest extends ComponentTestCase
{
    public function test_public_layout_is_one_document_with_meta_tags(): void
    {
        $html = $this->render('<x-layouts.public title="Over ons" description="Korte & krachtig">Inhoud</x-layouts.public>');

        $this->assertSame(1, substr_count(strtolower($html), '<!doctype html>'));
        $this->assertSame(1, preg_match_all('/<head[\s>]/', $html));
        $this->assertSame(1, preg_match_all('/<body[\s>]/', $html));
        $this->assertSame(['Over ons - Nacht Van Cuijk'], $this->texts('//head/title', $html));
        $this->assertXpathCount(1, '//meta[@name="description"][@content="Korte & krachtig"]', $html);
        $this->assertXpathCount(1, '//meta[@property="og:title"][@content="Over ons - Nacht Van Cuijk"]', $html);
        $this->assertXpathCount(1, '//meta[@property="og:url"][@content="'.url()->current().'"]', $html);
        $this->assertXpathCount(1, '//meta[@property="og:image"][@content="'.asset('images/logo.png').'"]', $html);
        $this->assertXpathCount(1, '//link[@rel="canonical"][@href="'.url()->current().'"]', $html);
        $this->assertXpathCount(1, '//link[@rel="icon"][@href="'.asset('images/logo.ico').'"]', $html);
        $this->assertXpathCount(1, '//body/div[@class="public-layout"]/footer', $html);
        $this->assertXpathCount(1, '//body/div/a[@class="public-layout__skip"][@href="#main"]', $html);
        $this->assertXpathCount(1, '//body/div/main[@id="main"]', $html);
        $this->assertStringContainsString('Inhoud', $html);
    }

    public function test_public_layout_has_default_title_and_description(): void
    {
        $html = $this->render('<x-layouts.public>x</x-layouts.public>');

        $this->assertSame(['Nacht Van Cuijk'], $this->texts('//head/title', $html));
        $this->assertXpathCount(1, '//meta[@name="description"][starts-with(@content, "De Nacht van Cuijk is een game-evenement")]', $html);
    }

    public function test_title_is_escaped(): void
    {
        $html = $this->render('<x-layouts.public :title="$title">x</x-layouts.public>', ['title' => '<script>a</script> & b']);

        $this->assertStringContainsString('<title>&lt;script&gt;a&lt;/script&gt; &amp; b - Nacht Van Cuijk</title>', $html);
    }

    public function test_head_and_scripts_stacks_and_body_attributes(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-layouts.public id="kiosk">
                @push('head') <meta name="extra-head" content="1"> @endpush
                @push('scripts') <script src="/extra.js"></script> @endpush
            </x-layouts.public>
        BLADE);

        $this->assertXpathCount(1, '//head/meta[@name="extra-head"]', $html);
        $this->assertXpathCount(1, '//body[@id="kiosk"]/script[@src="/extra.js"]', $html);
        $this->assertXpathCount(1, '//meta[@name="viewport"][@content="width=device-width, initial-scale=1.0"]', $html);
    }

    public function test_bare_layout_has_no_navigation_or_footer(): void
    {
        $html = $this->render('<x-layouts.public bare><p id="x">x</p></x-layouts.public>');

        $this->assertXpathCount(1, '//body/main/p[@id="x"]', $html);
        $this->assertXpathCount(0, '//header', $html);
        $this->assertXpathCount(0, '//footer', $html);
    }

    public function test_recaptcha_script_is_loaded_once_and_only_when_used(): void
    {
        config(['services.recaptcha.site_key' => 'site-key']);

        $without = $this->render('<x-layouts.public>x</x-layouts.public>');
        $with = $this->render('<x-layouts.public><x-recaptcha /><x-recaptcha /></x-layouts.public>');

        $this->assertStringNotContainsString('recaptcha/api.js', $without);
        $this->assertSame(1, substr_count($with, 'https://www.google.com/recaptcha/api.js'));
        $this->assertXpathCount(2, '//div[@class="g-recaptcha"][@data-sitekey="site-key"]', $with);
    }

    public function test_panel_layout_has_csrf_meta_nav_and_stacks(): void
    {
        session()->put('_token', 'token-123');

        $html = $this->render(<<<'BLADE'
            <x-layouts.panel title="Aanmeldingen">
                <p id="content">x</p>
                @push('head') <meta name="extra-head" content="1"> @endpush
                @push('scripts') <script src="/extra.js"></script> @endpush
            </x-layouts.panel>
        BLADE);

        $this->assertSame(['Aanmeldingen - Panel - Nacht van Cuijk'], $this->texts('//head/title', $html));
        $this->assertXpathCount(1, '//meta[@name="csrf-token"][@content="token-123"]', $html);
        $this->assertXpathCount(1, '//link[@rel="icon"][@href="'.asset('images/panel/logo.ico').'"]', $html);
        $this->assertXpathCount(1, '//body[@class="panel-layout"]/header[@class="panel-nav"]', $html);
        $this->assertXpathCount(1, '//body/main[@class="panel-layout__content"]/p[@id="content"]', $html);
        $this->assertXpathCount(1, '//head/meta[@name="extra-head"]', $html);
        $this->assertXpathCount(1, '//script[@src="/extra.js"]', $html);
    }

    public function test_panel_guest_layout_shows_panel_logo_without_nav(): void
    {
        session()->put('_token', 'token-123');

        $html = $this->render('<x-layouts.panel-guest title="Login"><form id="loginForm"></form></x-layouts.panel-guest>');

        $this->assertXpathCount(1, '//meta[@name="csrf-token"][@content="token-123"]', $html);
        $this->assertXpathCount(1, '//div[@class="panel-guest-layout__logo"]/img[@src="'.asset('images/panel/logo.png').'"]', $html);
        $this->assertXpathCount(1, '//div[@class="panel-guest-layout__box"]/form[@id="loginForm"]', $html);
        $this->assertXpathCount(0, '//nav', $html);
        $this->assertFileExists(public_path('images/panel/logo.png'));
        $this->assertFileExists(public_path('images/panel/logo.ico'));
    }
}
