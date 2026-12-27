<?php

namespace Tests\Feature\Components;

use App\Enums\ImageFocus;
use App\Support\Images\PageImage;

class PublicComponentTest extends ComponentTestCase
{
    public function test_button_renders_a_submit_button_with_merged_attributes(): void
    {
        $html = $this->render('<x-button class="extra" disabled>Inschrijven</x-button>');

        $this->assertXpathCount(1, '//button[@type="submit"][@class="button extra"][@disabled]', $html);
        $this->assertXpathCount(0, '//div', $html);
        $this->assertXpathCount(1, '//button[@type="button"]', $this->render('<x-button type="button">x</x-button>'));
    }

    public function test_button_variants_become_modifiers(): void
    {
        $html = $this->render('<x-button variant="secondary small">x</x-button>');

        $this->assertXpathCount(1, '//button[@class="button button--secondary button--small"]', $html);
    }

    public function test_button_with_href_is_a_link(): void
    {
        $html = $this->render('<x-button :href="$url" target="_blank" variant="large">Ga</x-button>', ['url' => '/a?b=1&c="2"']);

        $this->assertXpathCount(1, '//a[@class="button button--large"][@href=\'/a?b=1&c="2"\'][@target="_blank"][@rel="noopener noreferrer"]', $html);
        $this->assertXpathCount(0, '//button', $html);
        $this->assertXpathCount(0, '//a[@rel]', $this->render('<x-button href="/x">x</x-button>'));
    }

    public function test_alert_sets_role_escapes_and_hides_when_empty(): void
    {
        $error = $this->render('<x-alert type="error" :message="$m" class="extra" />', ['m' => '<b>fout</b>']);

        $this->assertXpathCount(1, '//div[@class="alert alert--error extra"][@role="alert"]', $error);
        $this->assertStringContainsString('&lt;b&gt;fout&lt;/b&gt;', $error);
        $this->assertXpathCount(1, '//div[@class="alert alert--success"][@role="status"]', $this->render('<x-alert type="success">Gelukt</x-alert>'));
        $this->assertXpathCount(1, '//div[@class="alert alert--warning"][@role="status"]', $this->render('<x-alert type="warning">Let op</x-alert>'));
        $this->assertSame('', trim($this->render('<x-alert :message="null" />')));
    }

    public function test_recaptcha_shows_errors_and_skips_the_widget_without_a_key(): void
    {
        config(['services.recaptcha.site_key' => null]);
        $this->withViewErrors(['g-recaptcha-response' => 'Vul de reCAPTCHA in']);

        $html = $this->render('<x-recaptcha class="extra" />');

        $this->assertXpathCount(1, '//div[@class="recaptcha extra"]/span[@class="recaptcha__error"][@role="alert"][.="Vul de reCAPTCHA in"]', $html);
        $this->assertXpathCount(0, '//*[@data-sitekey]', $html);
    }

    public function test_image_renders_the_widths_and_focus_of_a_photo_and_nothing_without_one(): void
    {
        $image = PageImage::for('images/home/hero-2200.jpg', 'Een <gamer>', ImageFocus::TopRight);

        $html = $this->render('<x-public.image :image="$image" class="extra" />', ['image' => $image]);

        $this->assertXpathCount(1, '//img[@class="extra"][@src="'.asset('images/home/hero-2200.jpg').'"][@width="2200"][@height="1321"][@loading="lazy"][@sizes="100vw"]', $html);
        $this->assertXpathCount(1, '//img[@alt="Een <gamer>"][@style="--focus: 100% 0%"][contains(@srcset, "images/home/hero-900.jpg 900w")]', $html);
        $this->assertXpathCount(1, '//img[@loading="eager"]', $this->render('<x-public.image :image="$image" loading="eager" />', ['image' => $image]));
        $this->assertSame('', trim($this->render('<x-public.image :image="null" />')));
    }

    public function test_bundled_photos_exist_in_every_width_and_stay_small(): void
    {
        foreach (['hero-2200', 'welcome-1400', 'room-1500', 'table-1400', 'focus-1400', 'night-2000'] as $name) {
            $image = PageImage::for("images/home/{$name}.jpg");
            preg_match_all('#images/home/[a-z]+-\d+\.jpg#', $image->srcset, $files);

            $this->assertNotEmpty($files[0]);
            foreach ($files[0] as $file) {
                $this->assertFileExists(public_path($file));
                $this->assertLessThan(300_000, filesize(public_path($file)));
            }
        }
    }

    public function test_action_is_a_button_for_signing_up_and_outside_links_and_a_text_link_otherwise(): void
    {
        $action = fn (string $url, string $label = 'Ga'): string => $this->render('<x-public.action :label="$label" :url="$url" />', compact('url', 'label'));

        $this->assertXpathCount(1, '//a[@class="button button--large"][@href="'.url('/inschrijven').'"][not(@target)]', $action('/inschrijven'));
        $this->assertXpathCount(1, '//a[@class="button button--large"][@target="_blank"][@rel="noopener noreferrer"]', $action('https://example.test'));
        $this->assertXpathCount(1, '//a[@class="public-section__link"][@href="'.url('/contact').'"]', $action('/contact'));
        $this->assertXpathCount(1, '//a[@class="public-section__link"][@target="_blank"]', $action('https://discord.gg/x'));

        foreach (['javascript:alert(1)', '//evil.test', '/\\evil.test', 'data:text/html,x', ''] as $url) {
            $this->assertSame('', trim($action($url)), $url);
        }
        $this->assertSame('', trim($action('/contact', '  ')));
    }

    public function test_rich_text_renders_markdown_without_typed_html(): void
    {
        $html = $this->render('<x-public.rich-text :text="$text" />', ['text' => "**vet** <img src=x onerror=alert(1)>\n\n- een"]);

        $this->assertXpathCount(1, '//div[@class="public-text"]//strong', $html);
        $this->assertXpathCount(1, '//div[@class="public-text"]//li', $html);
        $this->assertXpathCount(0, '//img', $html);
        $this->assertSame('', trim($this->render('<x-public.rich-text :text="null" />')));
    }

    public function test_place_is_a_radio_with_the_places_left(): void
    {
        $html = $this->render('<x-public.place :id="7" number="A1.01" :capacity="20" :taken="11" checked />');

        $this->assertXpathCount(1, '//label[@class="public-place"][@for="classroom_id-7"]/input[@type="radio"][@name="classroom_id"][@value="7"][@checked]', $html);
        $this->assertSame(['9 vrij'], $this->texts('//span[@class="public-place__free"]', $html));

        // A full room cannot be chosen, also not by old input, and more signups than seats stay "vol".
        $full = $this->render('<x-public.place :id="8" number="B" :capacity="2" :taken="5" checked />');

        $this->assertXpathCount(1, '//input[@disabled]', $full);
        $this->assertXpathCount(0, '//input[@checked]', $full);
        $this->assertSame(['vol'], $this->texts('//span[@class="public-place__free"]', $full));
    }

    public function test_game_card_with_href_is_a_link_without_a_check_box(): void
    {
        $html = $this->render('<x-public.game-card href="/competities" title="Valorant" image="a.png" />');

        $this->assertXpathCount(1, '//a[@class="public-game-card__label"][@href="/competities"]/span[@class="public-game-card__frame"]/img[@alt=""]', $html);
        $this->assertXpathCount(0, '//input', $html);
    }

    public function test_sponsor_card(): void
    {
        $html = $this->render(
            '<x-public.sponsor-card :name="$name" logo="images/sponsors/avm.png" url="https://example.test" />',
            ['name' => 'A & <B>'],
        );

        $this->assertXpathCount(1, '//article[@class="public-sponsor-card"]/a[@href="https://example.test"][@rel="noopener noreferrer"]/img[@src="'.asset('images/sponsors/avm.png').'"][@loading="lazy"][@width][@height]', $html);
        $this->assertXpathCount(1, '//h3[@class="public-sponsor-card__name"]', $html);
        $this->assertStringContainsString('A &amp; &lt;B&gt;', $html);
    }

    public function test_sponsor_card_without_usable_url_has_no_link_target(): void
    {
        foreach ([null, '', 'javascript:alert(1)', ' JavaScript:alert(1)'] as $url) {
            $html = $this->render('<x-public.sponsor-card name="A" logo="a.png" :url="$url" />', ['url' => $url]);

            $this->assertXpathCount(1, '//a[@class="public-sponsor-card__link"]', $html);
            $this->assertXpathCount(0, '//a[@href]', $html);
        }
    }

    public function test_game_card_uses_ids_and_checked_prop(): void
    {
        $html = $this->render('<x-public.game-card :id="4" title="CS:GO" image="images/CompetitionGames/csgo.png" checked />');

        $this->assertXpathCount(1, '//div[@class="public-game-card"]/input[@type="checkbox"][@id="game-4"][@name="games[]"][@value="4"][@checked]', $html);
        $this->assertXpathCount(1, '//label[@for="game-4"]/span[@class="public-game-card__frame"]/img[@alt=""][@loading="lazy"]', $html);
        $this->assertSame(['CS:GO'], $this->texts('//label/span[@class="public-game-card__title"]', $html));
    }

    public function test_game_card_restores_old_selection(): void
    {
        $this->withOld(['games' => ['5']]);

        $this->assertXpathCount(0, '//input[@checked]', $this->render('<x-public.game-card :id="4" title="a" image="a.png" checked />'));
        $this->assertXpathCount(1, '//input[@checked]', $this->render('<x-public.game-card :id="5" title="b" image="b.png" />'));
    }

    public function test_timeline_renders_nothing_without_items(): void
    {
        $this->assertSame('', trim($this->render('<x-public.timeline :items="collect()" />')));
    }

    public function test_timeline_shows_date_title_text_and_optional_image(): void
    {
        $item = fn (?string $text, ?string $image) => (object) [
            'title' => 'Eerste <editie>', 'happened_on' => new \DateTimeImmutable('2009-03-07'), 'description' => $text, 'image_path' => $image,
        ];

        $one = $this->render('<x-public.timeline :items="$items" />', ['items' => collect([$item('Tekst & meer', 'storage/timeline/a.jpg')])]);

        $this->assertSame(['7 maart 2009'], $this->texts('//ol[@class="public-timeline"]/li/time[@datetime="2009-03-07"]', $one));
        $this->assertSame(['Tekst & meer'], $this->texts('//p[@class="public-timeline__text"]', $one));
        $this->assertXpathCount(1, '//img[@class="public-timeline__image"][@src="'.asset('storage/timeline/a.jpg').'"][@loading="lazy"][@width][@height]', $one);
        $this->assertStringContainsString('Eerste &lt;editie&gt;', $one);

        $many = $this->render('<x-public.timeline :items="$items" />', ['items' => array_fill(0, 15, $item(null, null))]);

        $this->assertXpathCount(15, '//li[@class="public-timeline__item"]', $many);
        $this->assertXpathCount(0, '//img', $many);
        $this->assertXpathCount(0, '//p', $many);
    }
}
