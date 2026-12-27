<?php

namespace Tests\Feature\Content;

use App\Models\Event;
use App\Rules\SafeLink;
use App\Support\Content\EventPlaceholders;
use PHPUnit\Framework\Attributes\DataProvider;

class EventPlaceholdersTest extends ContentTestCase
{
    private const ALL = '{editie}|{datum}|{tijd}|{eindtijd}|{locatie}|{adres}|{frietkar}';

    public function test_the_values_of_an_event(): void
    {
        $event = Event::factory()->make([
            'name' => 'Zomereditie', 'starts_at' => '2027-06-11 18:00:00', 'ends_at' => '2027-06-12 08:30:00',
            'location_name' => 'De Schuur', 'location_address' => 'Dorpsstraat 1, Cuijk', 'snack_car_price' => 6.5,
        ]);

        $this->assertSame("Zomereditie|11 juni 2027|18:00|8:30|De Schuur|Dorpsstraat 1, Cuijk|€\u{00A0}6,50", EventPlaceholders::plain(self::ALL, $event));
    }

    public function test_an_event_without_end_time_or_location_gets_the_usual_ones(): void
    {
        $event = Event::factory()->make(['snack_car_price' => 0]);

        $this->assertSame('7:00|Koning Willem 1 College|Jan van Cuijkstraat 52, 5431 GC Cuijk|gratis', EventPlaceholders::plain('{eindtijd}|{locatie}|{adres}|{frietkar}', $event));
    }

    public function test_without_an_event_nothing_becomes_empty(): void
    {
        $this->assertSame(
            'Nacht van Cuijk|Datum volgt|17:00|7:00|Koning Willem 1 College|Jan van Cuijkstraat 52, 5431 GC Cuijk|prijs volgt',
            EventPlaceholders::plain(self::ALL, null),
        );
        $this->assertSame('', EventPlaceholders::plain(null, null));
        $this->assertSame('', (string) EventPlaceholders::html(null, null));
    }

    public function test_unknown_words_between_braces_stay(): void
    {
        $this->assertSame('{datun} {Datum} Datum volgt', EventPlaceholders::plain('{datun} {Datum} {datum}', null));
    }

    public function test_markdown_is_rendered_without_raw_html_or_unsafe_links(): void
    {
        $html = (string) EventPlaceholders::html("**{datum}**\n\n<script>alert(1)</script>\n\n<img src=x onerror=alert(2)>\n\n[a](javascript:alert(3)) [b](data:text/html,x) [c](/signup)", null);

        $this->assertStringContainsString('<strong>Datum volgt</strong>', $html);
        $this->assertStringContainsString('href="/signup"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('data:', $html);
    }

    public function test_values_cannot_add_markup(): void
    {
        $event = Event::factory()->make(['name' => '<b>x</b> [y](https://z.example)']);

        $html = (string) EventPlaceholders::html('Kom naar {editie}', $event);

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    /** @return array<string, array{string, bool}> */
    public static function links(): array
    {
        return [
            'own page' => ['/signup', true],
            'own page with query' => ['/competitions?game=1#top', true],
            'https' => ['https://discord.gg/3zhYPS3gZM', true],
            'mailto' => ['mailto:info@denachtvancuijk.nl', true],
            'http' => ['http://example.com', false],
            'javascript' => ['javascript:alert(1)', false],
            'capital javascript' => ['JavaScript:alert(1)', false],
            'data' => ['data:text/html,x', false],
            'other host without scheme' => ['//evil.example', false],
            'backslash' => ['/\\evil.example', false],
            'relative' => ['inschrijven', false],
            'spaces' => [' /signup', false],
            'tab inside' => ["/\t/evil.example", false],
            'login in address' => ['https://site.nl@evil.example', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('links')]
    public function test_safe_links(string $url, bool $allowed): void
    {
        $this->assertSame($allowed, SafeLink::allows($url));
    }
}
