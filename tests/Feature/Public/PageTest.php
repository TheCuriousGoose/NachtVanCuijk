<?php

namespace Tests\Feature\Public;

use App\Models\Classroom;
use App\Models\HotLap;
use App\Models\Signup;
use App\Models\Sponsor;
use Illuminate\Support\Facades\DB;

class PageTest extends PublicTestCase
{
    public function test_home_without_any_data(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Datum volgt')
            ->assertSee('Koning Willem 1 College')
            ->assertDontSee('De eerstvolgende editie')
            ->assertDontSee('De eerste paar aanmeldingen')
            ->assertDontSee('Mede mogelijk gemaakt door');
    }

    public function test_home_with_an_event_and_sponsors(): void
    {
        $this->travelTo('2027-03-01 09:00:00');
        $this->currentEvent();
        Sponsor::factory()->create(['name' => 'Ubisoft', 'website_url' => 'https://ubisoft.example']);

        $this->get('/')
            ->assertOk()
            ->assertSee('5 maart 2027, aanvang vanaf 17:00')
            ->assertSee('Nog 4 dagen')
            ->assertSee('17:00 t/m 7:00')
            ->assertSee("frietkar (€\u{00A0}7,50)")
            ->assertSee('Jan van Cuijkstraat 52')
            ->assertSee('De eerste paar aanmeldingen')
            ->assertSee('Mede mogelijk gemaakt door')
            ->assertSee('Ubisoft')
            ->assertSee('https://ubisoft.example')
            // Nothing to show yet: no games, lap times or classrooms.
            ->assertDontSee('public-games', false)
            ->assertDontSee('Er is nog plek');
    }

    public function test_home_days_left(): void
    {
        $this->currentEvent();

        $this->travelTo('2027-03-04 23:00:00');
        $this->get('/')->assertSee('Nog 1 dag')->assertDontSee('Nog 1 dagen');

        $this->travelTo('2027-03-05 09:00:00');
        $this->get('/')->assertSee('Vandaag');

        $this->travelTo('2027-03-07 09:00:00');
        $this->get('/')->assertDontSee('public-hero__note', false);
    }

    public function test_home_shows_the_games_of_the_current_edition_and_no_lap_times(): void
    {
        $event = $this->currentEvent();
        $this->gameFor($event, 'Valorant');
        $this->gameFor($this->olderEvent(), 'Oude Game');
        HotLap::factory()->for($event)->create(['name' => 'Snelste Rijder', 'lap_time_ms' => 64_158]);

        $this->get('/')
            ->assertSee('Valorant')
            ->assertDontSee('Oude Game')
            ->assertDontSee('Snelste Rijder')
            ->assertDontSee('f1-hotlaps', false);
    }

    public function test_home_shows_places_left_per_classroom_without_names(): void
    {
        $event = $this->currentEvent();
        $free = Classroom::factory()->create(['number' => '1.19C', 'capacity' => 3]);
        $full = Classroom::factory()->create(['number' => '2.05B', 'capacity' => 1]);
        Signup::factory()->for($event)->for($free)->create(['first_name' => 'Geheim', 'last_name' => 'Persoon']);
        Signup::factory()->for($event)->for($full)->create();
        Signup::factory()->count(3)->for($this->olderEvent())->for($free)->create();

        $this->get('/')
            ->assertSee('Er is nog plek')
            ->assertSee('Nog 2 van de 4 plekken vrij, verdeeld over 2 lokalen.')
            ->assertSeeInOrder(['1.19C', '2 vrij', '2.05B', 'vol'])
            ->assertDontSee('Geheim')
            ->assertDontSee('Persoon');

        $event->update(['signups_open' => false]);

        $this->get('/')->assertDontSee('Er is nog plek')->assertDontSee('1.19C');
    }

    public function test_home_does_not_offer_places_when_every_room_is_full(): void
    {
        $event = $this->currentEvent();
        $full = Classroom::factory()->create(['number' => '2.05B', 'capacity' => 1]);
        Signup::factory()->for($event)->for($full)->create();

        $this->get('/')->assertDontSee('Er is nog plek')->assertDontSee('2.05B');
    }

    public function test_home_without_an_edition_shows_no_blocks_that_need_one(): void
    {
        $this->olderEvent();
        Classroom::factory()->create(['number' => '1.19C']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Datum volgt')
            ->assertSee('Vul je gegevens in en geef door of je mee-eet bij de frietkar (prijs volgt).')
            ->assertDontSee('public-hero__note', false)
            ->assertDontSee('public-games', false)
            ->assertDontSee('public-rooms', false)
            ->assertDontSee('public-cta', false)
            ->assertDontSee('1.19C');
    }

    public function test_home_lists_one_classroom_as_well_as_many(): void
    {
        $this->currentEvent(['snack_car_price' => 0]);
        Classroom::factory()->create(['number' => 'Z00', 'capacity' => 4]);

        $html = $this->get('/')
            ->assertSee('Nog 4 van de 4 plekken vrij, verdeeld over 1 lokaal.')
            ->assertSee('Vul je gegevens in en geef door of je mee-eet bij de frietkar (gratis).')
            ->getContent();

        $this->assertSame(1, substr_count($html, 'class="public-rooms__number"'));

        Classroom::factory()->count(14)->sequence(fn ($sequence) => ['number' => 'A'.$sequence->index, 'capacity' => 4])->create();

        $html = $this->get('/')->assertSee('Nog 60 van de 60 plekken vrij, verdeeld over 15 lokalen.')->getContent();

        $this->assertSame(15, substr_count($html, 'class="public-rooms__number"'));
    }

    public function test_home_counter_changes_at_fifty_signups(): void
    {
        $event = $this->currentEvent();
        Signup::factory()->count(49)->visitor()->for($event)->create();

        $this->get('/')->assertSee('De eerste paar aanmeldingen');

        Signup::factory()->visitor()->for($event)->create();

        $this->get('/')->assertSee('De aanmeldingen gaan al hard!');
    }

    public function test_home_counter_ignores_older_editions(): void
    {
        $this->currentEvent();
        Signup::factory()->count(50)->visitor()->for($this->olderEvent())->create();

        $this->get('/')->assertSee('De eerste paar aanmeldingen')->assertDontSee('De aanmeldingen gaan al hard!');
    }

    public function test_static_pages(): void
    {
        $this->get('/over-ons')->assertOk()->assertSee('Een Terugblik')->assertSee('Onze Missie');
        $this->get('/make-a-wish')->assertOk()->assertSee('Make-A-Wish Nederland')->assertSee('betaalverzoek.rabobank.nl');
        $this->get('/contact')->assertOk()->assertSee('Stuur ons een bericht.');
        $this->get('/algemene-voorwaarden')->assertOk()->assertSee('1. Tickets')->assertSee('7.2. De prijswinnaar');
    }

    public function test_terms_copy_is_complete(): void
    {
        $text = fn (string $html): string => preg_replace('/\s+/u', '', html_entity_decode(strip_tags($html)));

        preg_match('#<div class="center">(.*)</div>\s*</div>\s*<\?php#s', file_get_contents(base_path('legacy/algemene voorwaarden.php')), $legacy);

        $this->assertStringContainsString($text($legacy[1]), $text($this->get('/algemene-voorwaarden')->getContent()));
    }

    public function test_signup_page_without_an_event(): void
    {
        $this->get('/inschrijven')
            ->assertOk()
            ->assertSee('Datum volgt')
            ->assertSee('Inschrijven kan zodra de datum bekend is.')
            ->assertDontSee('name="first_name"', false);
    }

    public function test_signup_page_without_classrooms(): void
    {
        $this->currentEvent();

        $this->get('/inschrijven')
            ->assertOk()
            ->assertSee('name="first_name"', false)
            ->assertSee('Frietkar (€ 7,50)')
            ->assertSee('Er zijn geen lokalen met vrije plekken.');
    }

    public function test_signup_page_lists_free_places_of_the_current_edition(): void
    {
        $event = $this->currentEvent();
        $free = Classroom::factory()->create(['number' => '1.19C', 'capacity' => 2]);
        $full = Classroom::factory()->create(['number' => '2.05B', 'capacity' => 1]);
        Signup::factory()->for($event)->for($free)->create();
        Signup::factory()->for($event)->for($full)->create();
        Signup::factory()->count(5)->for($this->olderEvent())->for($free)->create();

        $html = $this->get('/inschrijven')
            ->assertOk()
            // Signups of another edition do not take places.
            ->assertSeeInOrder(['1.19C', '1 vrij', '2.05B', 'vol'])
            ->getContent();

        $this->assertMatchesRegularExpression('/value="'.$free->id.'" data-place="1\.19C"\s*>/', $html);
        $this->assertMatchesRegularExpression('/value="'.$full->id.'" data-place="2\.05B"\s+disabled/', $html);
    }

    public function test_signup_page_offers_news_about_later_editions_unticked(): void
    {
        $this->currentEvent();

        $html = $this->get('/inschrijven')->assertSee('Houd me per e-mail op de hoogte van volgende edities')->getContent();

        $this->assertMatchesRegularExpression('/name="wants_updates" value="1"\s*>/', $html);
    }

    public function test_hot_laps_show_the_gap_to_the_leader(): void
    {
        $event = $this->currentEvent();
        HotLap::factory()->for($event)->create(['name' => 'Snel', 'lap_time_ms' => 76_330]);
        HotLap::factory()->for($event)->create(['name' => 'Traag', 'lap_time_ms' => 141_005]);

        $this->get('/f1-hotlaps')->assertOk()->assertSee('Verschil')->assertSeeInOrder(['Snel', 'Traag', '2:21.005', '+64.675']);
    }

    public function test_signup_page_has_recaptcha_widget_when_configured(): void
    {
        $this->currentEvent();
        config(['services.recaptcha.site_key' => 'site-key']);

        $this->get('/inschrijven')->assertSee('data-sitekey="site-key"', false);
    }

    public function test_competitions_without_an_event(): void
    {
        $this->get('/competities')
            ->assertOk()
            ->assertSee('Aanmelden voor competities kan zodra de datum bekend is.')
            ->assertDontSee('name="email"', false);
    }

    public function test_competitions_without_games(): void
    {
        $this->currentEvent();
        $this->gameFor($this->olderEvent(), 'Oude Game');

        $this->get('/competities')
            ->assertOk()
            ->assertSee('Er zijn nog geen competities bekend.')
            ->assertDontSee('Oude Game');
    }

    public function test_competitions_lists_only_games_of_the_current_edition(): void
    {
        $event = $this->currentEvent();
        $game = $this->gameFor($event, 'Valorant');
        $this->gameFor($this->olderEvent(), 'Oude Game');

        $this->get('/competities')
            ->assertOk()
            ->assertSee('Valorant')
            ->assertSee('id="game-'.$game->id.'"', false)
            ->assertDontSee('Oude Game');
    }

    public function test_hot_laps_without_times(): void
    {
        $this->currentEvent();

        $this->get('/f1-hotlaps')->assertOk()->assertSee('Nog geen rondetijden.');
    }

    public function test_hot_laps_are_ordered_by_time(): void
    {
        $event = $this->currentEvent();
        HotLap::factory()->for($event)->create(['name' => 'Traag', 'lap_time_ms' => 90_000]);
        HotLap::factory()->for($event)->create(['name' => 'Snel', 'lap_time_ms' => 76_330]);
        HotLap::factory()->for($event)->create(['name' => 'Midden', 'lap_time_ms' => 80_005]);

        $this->get('/f1-hotlaps')
            ->assertOk()
            ->assertSeeInOrder(['Snel', '1:16.330', 'Midden', '1:20.005', 'Traag', '1:30.000']);
    }

    public function test_hot_laps_of_another_edition_are_not_shown(): void
    {
        $this->currentEvent();
        HotLap::factory()->for($this->olderEvent())->create(['name' => 'Vorige Editie']);

        $this->get('/f1-hotlaps')
            ->assertOk()
            ->assertSee('Nog geen rondetijden.')
            ->assertDontSee('Vorige Editie');
    }

    public function test_hot_laps_without_an_event_have_no_form(): void
    {
        HotLap::factory()->for($this->olderEvent())->create(['name' => 'Vorige Editie']);

        $this->get('/f1-hotlaps')
            ->assertOk()
            ->assertSee('Rondetijden invoeren kan zodra de datum bekend is.')
            ->assertSee('Nog geen rondetijden.')
            ->assertDontSee('Vorige Editie')
            ->assertDontSee('name="time"', false);
    }

    public function test_names_from_the_database_are_escaped(): void
    {
        $event = $this->currentEvent();
        $script = '<script>alert(1)</script>';
        Sponsor::factory()->create(['name' => $script, 'website_url' => 'javascript:alert(1)']);
        HotLap::factory()->for($event)->create(['name' => $script]);
        Classroom::factory()->create(['number' => $script]);
        $this->gameFor($event, $script);

        foreach (['/', '/inschrijven', '/competities', '/f1-hotlaps'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee($script)
                ->assertDontSee($script, false)
                ->assertDontSee('href="javascript:', false);
        }
    }

    public function test_query_count_does_not_grow_with_the_data(): void
    {
        $event = $this->currentEvent();
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $grow = function () use ($event): void {
            Classroom::factory()->create(['number' => fake()->unique()->numerify('Z###')]);
            Sponsor::factory()->create();
            HotLap::factory()->for($event)->create();
            Signup::factory()->for($event)->create();
            $this->gameFor($event, fake()->unique()->word());
        };
        $urls = ['/', '/inschrijven', '/competities', '/f1-hotlaps'];

        $grow();
        $before = array_map($count, $urls);
        $grow();
        $grow();

        $this->assertSame($before, array_map($count, $urls));
    }
}
