<?php

namespace Tests\Feature\Panel\System;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Services\Mail\SchedulerHeartbeat;
use App\Services\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class DashboardTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-02-03 12:00:00');
        $this->actingAs($this->panelUser('justin'));
    }

    public function test_without_an_edition(): void
    {
        $this->get(route('panel.home'))
            ->assertOk()
            ->assertSee('Welkom, justin.')
            ->assertSee('Er is nog geen editie.')
            ->assertSee(route('panel.events.create'))
            ->assertDontSee('Inschrijvingen per dag');
    }

    public function test_an_edition_without_signups_or_classrooms(): void
    {
        $this->current();

        $this->get(route('panel.home'))
            ->assertOk()
            ->assertSee('Nog geen inschrijvingen.')
            ->assertSee('Nog geen klaslokalen.')
            ->assertSee('Deze editie heeft nog geen games.')
            ->assertSee('0 deelnemers, 0 bezoekers')
            ->assertSee('€ 0,00')
            ->assertSee('Er zijn geen lokalen met plekken')
            ->assertDontSee('vorige editie');
    }

    public function test_the_numbers_of_the_edition(): void
    {
        $edition = $this->current();
        $other = Event::factory()->create(['starts_at' => '2028-01-01 17:00:00']);
        $full = Classroom::factory()->create(['number' => '1.01', 'capacity' => 2]);
        $roomy = Classroom::factory()->create(['number' => '2.01', 'capacity' => 10]);
        Classroom::factory()->create(['number' => '3.01', 'capacity' => 0]);

        $this->signups($edition, 1, ['classroom_id' => $full->id, 'is_present' => true, 'wants_snack_car' => true, 'has_paid_snack_car' => true]);
        $this->signups($edition, 1, ['classroom_id' => $full->id, 'wants_snack_car' => true]);
        $this->signups($edition, 1, ['classroom_id' => $roomy->id, 'wants_snack_car' => true]);
        $this->signups($edition, 2, ['classroom_id' => null, 'is_visitor' => true]);
        // Paid without having ordered does not count as an order.
        $this->signups($edition, 1, ['classroom_id' => $roomy->id, 'has_paid_snack_car' => true]);
        // Another edition never counts.
        $this->signups($other, 4, ['classroom_id' => $roomy->id, 'is_present' => true, 'wants_snack_car' => true]);

        $response = $this->get(route('panel.home'))->assertOk();

        $this->assertSame(
            ['total' => 6, 'visitors' => 2, 'present' => 1, 'snack_ordered' => 3, 'snack_paid' => 1, 'mail_failed' => 0],
            $response->viewData('totals'),
        );
        $response
            ->assertSee('4 deelnemers, 2 bezoekers')
            // 12 places; the full room has none left, the other has 8.
            ->assertSee('van 12 plekken in 3 lokalen')
            ->assertSee('33% bezet')
            ->assertSee('17% van de inschrijvingen is binnen')
            ->assertSee('€ 15,00')
            ->assertSee('3 besteld, 1 betaald')
            ->assertSeeInOrder(['1.01', '2 / 2 vol', '2.01', '2 / 10', '3.01', '0 / 0'])
            ->assertSee('Vol lokaal: 1.01.');
    }

    public function test_one_signup_is_written_in_the_singular(): void
    {
        $edition = $this->current();
        $this->signups($edition, 1, ['is_visitor' => false]);

        $this->get(route('panel.home'))
            ->assertSee('1 deelnemer, 0 bezoekers')
            ->assertSee('1 inschrijving op 3 feb.');
    }

    public function test_an_overfull_room_and_fifteen_rooms(): void
    {
        $edition = $this->current();
        $rooms = Classroom::factory()->count(15)->sequence(fn ($sequence) => ['number' => sprintf('L%02d', $sequence->index), 'capacity' => 1])->create();
        $this->signups($edition, 2, ['classroom_id' => $rooms[0]->id]);

        $this->get(route('panel.home'))
            ->assertOk()
            ->assertSee('2 / 1 te vol')
            ->assertSee('van 15 plekken in 15 lokalen')
            ->assertSee('L14');
    }

    public function test_five_hundred_signups(): void
    {
        $edition = $this->current();
        $room = Classroom::factory()->create(['capacity' => 1000]);
        Signup::factory()->count(500)->for($edition)->create(['classroom_id' => $room->id]);

        $this->get(route('panel.home'))
            ->assertOk()
            ->assertSee('500 deelnemers')
            ->assertSee('50% bezet')
            ->assertViewHas('latest', fn ($latest) => $latest->count() === 5);
    }

    public function test_signups_are_counted_per_day_with_empty_days_between(): void
    {
        $edition = $this->current();
        $this->signups($edition, 2, ['created_at' => '2027-01-31 23:59:00']);
        $this->signups($edition, 1, ['created_at' => '2027-02-02 00:00:00']);
        // Older than the chart window: counted apart.
        $this->signups($edition, 3, ['created_at' => '2026-12-01 10:00:00']);

        $days = $this->get(route('panel.home'))->viewData('days');

        $this->assertCount(30, $days['points']);
        $this->assertSame(3, $days['earlier']);
        $this->assertSame([0, 2, 0, 1, 0], array_column(array_slice($days['points'], -5), 'value'));
        $this->assertSame('3 feb', $days['points'][29]['label']);
    }

    public function test_the_chart_of_a_past_edition_ends_at_the_last_signup(): void
    {
        $edition = Event::factory()->active()->create(['starts_at' => '2026-12-04 17:00:00']);
        $this->signups($edition, 1, ['created_at' => '2026-11-20 10:00:00']);
        $this->signups($edition, 1, ['created_at' => '2026-11-22 10:00:00']);

        $days = $this->get(route('panel.home'))->viewData('days');

        $this->assertSame([1, 0, 1], array_column($days['points'], 'value'));
    }

    public function test_the_comparison_uses_the_same_number_of_days_before_the_start(): void
    {
        // Thirty days before the start of the current edition.
        $edition = $this->current();
        $previous = Event::factory()->create(['starts_at' => '2026-10-02 17:00:00']);
        $this->signups($previous, 3, ['created_at' => '2026-08-24 10:00:00']);
        $this->signups($previous, 2, ['created_at' => '2026-09-02 23:00:00']);
        $this->signups($previous, 4, ['created_at' => '2026-09-03 01:00:00']);
        // An even older edition is not the previous one.
        $this->signups(Event::factory()->create(['starts_at' => '2026-04-02 17:00:00']), 9);
        $this->signups($edition, 7);

        $this->get(route('panel.home'))
            ->assertViewHas('comparison', ['difference' => 2, 'days' => 30])
            ->assertSee('2 meer dan de vorige editie')
            ->assertSee('30 dagen voor de start');
    }

    public function test_fewer_signups_than_the_previous_edition(): void
    {
        $this->current();
        $previous = Event::factory()->create(['starts_at' => '2026-10-02 17:00:00']);
        $this->signups($previous, 2, ['created_at' => '2026-08-01 10:00:00']);

        $this->get(route('panel.home'))->assertSee('2 minder dan de vorige editie');
    }

    public function test_imported_signups_are_not_compared_by_date(): void
    {
        $this->current();
        $previous = Event::factory()->create(['starts_at' => '2026-10-02 17:00:00']);
        // All "created" at the time of the import, after the edition started.
        $this->signups($previous, 3, ['created_at' => '2027-01-10 10:00:00']);

        $this->get(route('panel.home'))
            ->assertSee('Van de vorige editie is niet bekend wanneer er is ingeschreven.')
            ->assertDontSee('dan de vorige editie');
    }

    public function test_after_the_start_the_totals_are_compared(): void
    {
        $edition = Event::factory()->active()->create(['starts_at' => '2027-02-03 09:00:00']);
        $previous = Event::factory()->create(['starts_at' => '2026-10-02 17:00:00']);
        $this->signups($previous, 3, ['created_at' => '2027-01-10 10:00:00']);
        $this->signups($edition, 3);

        $this->get(route('panel.home'))->assertSee('Evenveel als de vorige editie');
    }

    public function test_entries_per_game_most_first(): void
    {
        $edition = $this->current();
        [$quiet, $popular, $removed, $elsewhere] = CompetitionGame::factory()->count(4)->sequence(
            ['title' => 'Rustig'], ['title' => 'Populair'], ['title' => 'Uitgezet'], ['title' => 'Andere'],
        )->create()->all();
        $edition->competitionGames()->attach([$quiet->id, $popular->id]);
        Event::factory()->create(['starts_at' => '2026-10-02 17:00:00'])->competitionGames()->attach($elsewhere);
        $signups = $this->signups($edition, 2);
        $signups[0]->competitionGames()->attach([$popular->id, $removed->id]);
        $signups[1]->competitionGames()->attach($popular);

        $games = $this->get(route('panel.home'))->viewData('games');

        $this->assertSame(['Populair', 'Uitgezet', 'Rustig'], $games->pluck('title')->all());
        $this->assertSame([2, 1, 0], $games->map(fn ($game) => (int) $game->entries_count)->all());
    }

    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function states(): array
    {
        return [
            'open and coming' => [['is_active' => true], null],
            'closed' => [['is_active' => true, 'signups_open' => false], 'De inschrijving is gesloten.'],
            'not active' => [['is_active' => false], 'Er is geen actieve editie'],
            'over and open' => [['is_active' => true, 'starts_at' => '2027-01-01 17:00:00'], 'De actieve editie is voorbij en de inschrijving staat nog open.'],
            'over and closed' => [['is_active' => true, 'signups_open' => false, 'starts_at' => '2027-01-01 17:00:00'], 'De actieve editie is voorbij.'],
        ];
    }

    #[DataProvider('states')]
    public function test_the_attention_list_follows_the_edition(array $attributes, ?string $message): void
    {
        Event::factory()->create($attributes + ['starts_at' => '2027-03-05 17:00:00']);
        Classroom::factory()->create(['capacity' => 10]);

        $response = $this->get(route('panel.home'))->assertOk();
        $texts = array_column($response->viewData('attention'), 'text');

        if ($message === null) {
            $this->assertNotContains('De inschrijving is gesloten.', $texts);
            $response->assertDontSee('Er is geen actieve editie')->assertDontSee('voorbij');
        } else {
            $response->assertSee($message);
        }
    }

    public function test_failed_confirmations_are_listed_with_a_link_to_them(): void
    {
        $edition = $this->current();
        $this->signups($edition, 2, ['confirmation_failed_at' => now()]);
        $this->signups($edition, 1, ['confirmation_sent_at' => now()]);

        $this->get(route('panel.home'))
            ->assertSee('Bij 2 inschrijvingen is de bevestigingsmail mislukt.')
            ->assertSee(e(route('panel.signups.index', ['event' => $edition->id, 'confirmation' => 'failed'])), false);
    }

    public function test_mail_problems_are_listed_until_they_are_solved(): void
    {
        $this->current();

        $this->get(route('panel.home'))
            ->assertSee('E-mails komen nu niet aan')
            ->assertSee('Mailings worden nu niet verstuurd');

        config(['mail.default' => 'smtp']);
        SchedulerHeartbeat::record();

        $this->get(route('panel.home'))
            ->assertDontSee('E-mails komen nu niet aan')
            ->assertDontSee('Mailings worden nu niet verstuurd');

        $this->travel(6)->minutes();

        $this->get(route('panel.home'))->assertSee('Mailings worden nu niet verstuurd');
    }

    public function test_names_are_escaped(): void
    {
        $edition = $this->current();
        $room = Classroom::factory()->create(['number' => '<i>9</i>', 'capacity' => 1]);
        $edition->competitionGames()->attach(CompetitionGame::factory()->create(['title' => '<b>Vet</b>']));
        $this->signups($edition, 1, ['classroom_id' => $room->id, 'first_name' => '<script>alert(1)</script>']);

        $this->get(route('panel.home'))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<i>9</i>', false)
            ->assertDontSee('<b>Vet</b>', false);
    }

    public function test_the_query_count_does_not_grow_with_the_data(): void
    {
        $edition = $this->current();
        $previous = Event::factory()->create(['starts_at' => '2026-10-02 17:00:00']);
        $this->fill($edition, $previous, 1);
        $small = $this->queries();

        $this->fill($edition, $previous, 6);

        $this->assertSame($small, $this->queries());
        $this->assertLessThanOrEqual(14, $small);
    }

    private function current(): Event
    {
        return Event::factory()->active()->create(['starts_at' => '2027-03-05 17:00:00', 'snack_car_price' => 7.5]);
    }

    /** @return list<Signup> */
    private function signups(Event $event, int $count, array $attributes = []): array
    {
        // The factory picks these at random; the numbers below must be known.
        return Signup::factory()->count($count)->for($event)->create($attributes + [
            'classroom_id' => null,
            'is_visitor' => false,
            'wants_snack_car' => false,
            'is_present' => false,
            'has_paid_snack_car' => false,
        ])->all();
    }

    private function fill(Event $edition, Event $previous, int $amount): void
    {
        for ($i = 0; $i < $amount; $i++) {
            $room = Classroom::factory()->create(['capacity' => 1]);
            $game = CompetitionGame::factory()->create();
            $edition->competitionGames()->attach($game);
            $this->signups($edition, 1, ['classroom_id' => $room->id])[0]->competitionGames()->attach($game);
            $this->signups($previous, 1, ['created_at' => '2026-09-01 10:00:00']);
        }
    }

    private function queries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('panel.home'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_it_warns_when_contact_messages_are_mailed_to_nobody(): void
    {
        $this->current();
        $warning = 'Niemand krijgt een e-mail bij een bericht van de contactpagina.';

        config(['mail.contact.address' => null]);
        $this->app->forgetScopedInstances();
        $this->get(route('panel.home'))->assertSee($warning);

        app(SiteSettings::class)->save(['contact_addresses' => 'balie@example.test']);
        $this->app->forgetScopedInstances();
        $this->get(route('panel.home'))->assertDontSee($warning);
    }
}
