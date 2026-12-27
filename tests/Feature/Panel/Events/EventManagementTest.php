<?php

namespace Tests\Feature\Panel\Events;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Services\Events\CurrentEventService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class EventManagementTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-15 12:00:00');
        $this->actingAs($this->panelUser());
    }

    public function test_overview_lists_events_newest_first_with_their_signups(): void
    {
        $old = $this->createEvent(['name' => 'Zomereditie', 'starts_at' => '2026-06-19 17:00:00']);
        $active = $this->createEvent(['name' => 'Wintereditie', 'starts_at' => '2027-03-05 17:00:00', 'is_active' => true]);
        $this->signup($old);
        $this->signup($old);

        $response = $this->get(route('panel.events.index'))
            ->assertOk()
            ->assertSeeInOrder(['Wintereditie', '5 maart 2027', 'Zomereditie', '19 juni 2026'])
            ->assertSee('Actief')
            ->assertSee(route('panel.signups.index', ['event' => $old->id]))
            ->assertSee(route('panel.signups.index', ['event' => $active->id]))
            ->assertSee(route('panel.events.create'));

        $this->assertSame([0, 2], $response->viewData('events')->pluck('signups_count')->all());
    }

    public function test_overview_without_events(): void
    {
        $this->get(route('panel.events.index'))
            ->assertOk()
            ->assertSee('Er is nog geen editie aangemaakt.')
            ->assertSee(route('panel.events.create'));
    }

    public function test_overview_offers_deletion_only_when_it_is_possible(): void
    {
        $empty = $this->createEvent();
        $withSignups = $this->createEvent();
        $this->signup($withSignups);
        $active = $this->createEvent(['is_active' => true]);

        $response = $this->get(route('panel.events.index'))->assertOk();

        $response->assertSee('id="delete-'.$empty->id.'"', false);

        foreach ([$withSignups, $active] as $kept) {
            $response->assertDontSee('id="delete-'.$kept->id.'"', false);
        }
    }

    public function test_activation_asks_for_confirmation_and_names_the_event(): void
    {
        $upcoming = $this->createEvent(['name' => 'Lente', 'starts_at' => '2027-04-02 17:00:00']);
        $past = $this->createEvent(['name' => 'Herfst', 'starts_at' => '2026-10-02 17:00:00']);
        $active = $this->createEvent(['is_active' => true]);

        $this->get(route('panel.events.index'))
            ->assertOk()
            ->assertSee(route('panel.events.activate', $upcoming))
            ->assertSee(route('panel.events.activate', $past))
            ->assertDontSee(route('panel.events.activate', $active))
            ->assertSee('Editie actief maken?')
            ->assertSee('Lente - 2 april 2027 wordt de actieve editie.')
            ->assertSeeInOrder(['Herfst - 2 oktober 2026 wordt de actieve editie.', 'Let op: deze editie ligt in het verleden.']);

        $this->assertSame(1, substr_count($this->get(route('panel.events.index'))->getContent(), 'ligt in het verleden'));
    }

    public function test_a_new_event_is_prefilled_from_the_latest_one(): void
    {
        [$first, $second] = CompetitionGame::factory()->count(2)->create()->all();
        $this->createEvent(['starts_at' => '2026-06-19 17:00:00', 'snack_car_price' => 5])
            ->competitionGames()->attach($second);
        $this->createEvent(['starts_at' => '2026-12-18 17:00:00', 'snack_car_price' => 8.5])
            ->competitionGames()->attach($first);

        $response = $this->get(route('panel.events.create'))
            ->assertOk()
            ->assertSee('value="8,50"', false);

        $this->assertSame([$first->id], $response->viewData('selectedGames'));
        $this->assertFalse($response->viewData('event')->exists);
    }

    public function test_the_first_event_starts_without_price_or_games(): void
    {
        CompetitionGame::factory()->create();

        $response = $this->get(route('panel.events.create'))
            ->assertOk()
            ->assertSee('value="0,00"', false);

        $this->assertSame([], $response->viewData('selectedGames'));
    }

    public function test_a_new_event_is_stored_inactive_with_its_games(): void
    {
        $active = $this->createEvent(['is_active' => true]);
        [$first, $second] = CompetitionGame::factory()->count(3)->create()->all();

        $this->post(route('panel.events.store'), $this->input([
            'name' => '  Lente editie  ',
            'games' => [(string) $first->id, (string) $second->id],
            'is_active' => '1',
        ]))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('success');

        $event = Event::query()->whereKeyNot($active->id)->sole();
        $this->assertSame('Lente editie', $event->name);
        $this->assertSame('2027-04-02 17:30:00', $event->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('7.50', $event->snack_car_price);
        $this->assertFalse($event->is_active);
        $this->assertSame([$first->id, $second->id], $event->competitionGames()->orderBy('competition_games.id')->get()->modelKeys());
        $this->assertTrue($active->is(app(CurrentEventService::class)->active()));
    }

    public function test_an_event_can_be_stored_without_games(): void
    {
        $this->post(route('panel.events.store'), $this->input())->assertSessionHasNoErrors();

        $this->assertSame(0, Event::query()->sole()->competitionGames()->count());
    }

    /** @return array<string, array{string, string}> */
    public static function prices(): array
    {
        return [
            'comma' => ['7,50', '7.50'],
            'point' => ['7.50', '7.50'],
            'whole' => ['8', '8.00'],
            'one decimal' => ['0,5', '0.50'],
            'free' => ['0', '0.00'],
        ];
    }

    #[DataProvider('prices')]
    public function test_the_price_accepts_a_comma_and_a_point(string $input, string $stored): void
    {
        $this->post(route('panel.events.store'), $this->input(['snack_car_price' => $input]))
            ->assertSessionHasNoErrors();

        $this->assertSame($stored, Event::query()->sole()->snack_car_price);
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidInput(): array
    {
        return [
            'no name' => ['name', '', 'name'],
            'long name' => ['name', str_repeat('a', 256), 'name'],
            'no date' => ['starts_at', '', 'starts_at'],
            'no time' => ['starts_at', '2027-04-02', 'starts_at'],
            'impossible date' => ['starts_at', '2027-02-30T17:00', 'starts_at'],
            'year too early' => ['starts_at', '0027-04-02T17:00', 'starts_at'],
            'year too late' => ['starts_at', '9999-04-02T17:00', 'starts_at'],
            'no price' => ['snack_car_price', '', 'snack_car_price'],
            'negative price' => ['snack_car_price', '-1', 'snack_car_price'],
            'three decimals' => ['snack_car_price', '7,505', 'snack_car_price'],
            'thousands separator' => ['snack_car_price', '1.234,50', 'snack_car_price'],
            'text price' => ['snack_car_price', 'gratis', 'snack_car_price'],
            'huge price' => ['snack_car_price', '1000000', 'snack_car_price'],
            'games not a list' => ['games', 'csgo', 'games'],
            'unknown game' => ['games', ['999'], 'games.0'],
            'text game' => ['games', ['csgo'], 'games.0'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(string $field, mixed $value, string $error): void
    {
        $this->from(route('panel.events.create'))
            ->post(route('panel.events.store'), $this->input([$field => $value]))
            ->assertRedirect(route('panel.events.create'))
            ->assertSessionHasErrors($error);

        $this->assertSame(0, Event::query()->count());
    }

    public function test_the_same_game_cannot_be_sent_twice(): void
    {
        $game = CompetitionGame::factory()->create();

        $this->post(route('panel.events.store'), $this->input(['games' => [$game->id, $game->id]]))
            ->assertSessionHasErrors('games.0');
    }

    public function test_a_returned_form_shows_the_price_as_typed(): void
    {
        $this->followingRedirects()
            ->from(route('panel.events.create'))
            ->post(route('panel.events.store'), $this->input(['name' => '', 'snack_car_price' => '7,50']))
            ->assertSee('value="7,50"', false);
    }

    public function test_a_failed_submit_keeps_the_input_and_shows_the_error(): void
    {
        [$ticked, $unticked] = CompetitionGame::factory()->count(2)->create()->all();

        $this->followingRedirects()
            ->from(route('panel.events.create'))
            ->post(route('panel.events.store'), $this->input([
                'name' => 'Onthouden naam',
                'snack_car_price' => 'gratis',
                'games' => [$ticked->id],
            ]))
            ->assertOk()
            ->assertSee('value="Onthouden naam"', false)
            ->assertSee('value="2027-04-02T17:30"', false)
            ->assertSee('value="gratis"', false)
            ->assertSee('Vul een bedrag in van 0 of hoger')
            ->assertSeeInOrder(['value="'.$ticked->id.'" checked', 'value="'.$unticked->id.'"'], false)
            ->assertDontSee('value="'.$unticked->id.'" checked', false);
    }

    public function test_the_edit_form_shows_the_stored_values(): void
    {
        $game = CompetitionGame::factory()->create();
        $event = $this->createEvent(['name' => 'Bestaand', 'starts_at' => '2027-04-02 17:30:00', 'snack_car_price' => 7.5]);
        $event->competitionGames()->attach($game);

        $this->get(route('panel.events.edit', $event))
            ->assertOk()
            ->assertSee('value="Bestaand"', false)
            ->assertSee('value="2027-04-02T17:30"', false)
            ->assertSee('value="7,50"', false)
            ->assertSee('value="'.$game->id.'" checked', false)
            ->assertSee(route('panel.events.update', $event));
    }

    public function test_an_unknown_event_is_a_404(): void
    {
        $this->get(route('panel.events.edit', 999))->assertNotFound();
        $this->put(route('panel.events.update', 999), $this->input())->assertNotFound();
        $this->delete(route('panel.events.destroy', 999))->assertNotFound();
        $this->post(route('panel.events.activate', 999))->assertNotFound();
        $this->post(route('panel.events.open', 999))->assertNotFound();
        $this->post(route('panel.events.close', 999))->assertNotFound();
    }

    public function test_updating_changes_the_fields_and_syncs_the_games(): void
    {
        [$removed, $kept, $added] = CompetitionGame::factory()->count(3)->create()->all();
        $event = $this->createEvent();
        $event->competitionGames()->attach([$removed->id, $kept->id]);

        $this->put(route('panel.events.update', $event), $this->input([
            'name' => 'Nieuwe naam',
            'snack_car_price' => '9,25',
            'games' => [$kept->id, $added->id],
        ]))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');

        $event->refresh();
        $this->assertSame('Nieuwe naam', $event->name);
        $this->assertSame('9.25', $event->snack_car_price);
        $this->assertSame([$kept->id, $added->id], $event->competitionGames()->orderBy('competition_games.id')->get()->modelKeys());
    }

    public function test_the_form_cannot_change_which_event_is_active(): void
    {
        $active = $this->createEvent(['is_active' => true]);
        $inactive = $this->createEvent();

        $this->put(route('panel.events.update', $inactive), $this->input(['is_active' => '1']));
        $this->put(route('panel.events.update', $active), $this->input(['is_active' => '0']));

        $this->assertFalse($inactive->refresh()->is_active);
        $this->assertTrue($active->refresh()->is_active);
    }

    public function test_a_game_with_entries_stays_with_the_event(): void
    {
        [$played, $unused] = [
            CompetitionGame::factory()->create(['title' => 'Gespeelde game']),
            CompetitionGame::factory()->create(['title' => 'Lege game']),
        ];
        $event = $this->createEvent();
        $event->competitionGames()->attach([$played->id, $unused->id]);
        $signup = $this->signup($event);
        $signup->competitionGames()->attach($played);

        $this->put(route('panel.events.update', $event), $this->input(['games' => []]))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('warning', 'Niet verwijderd, omdat er al inschrijvingen voor zijn: Gespeelde game.');

        $this->assertSame([$played->id], $event->competitionGames()->get()->modelKeys());
        $this->assertSame([$played->id], $signup->competitionGames()->get()->modelKeys());

        $this->get(route('panel.events.index'))->assertSee('Niet verwijderd, omdat er al inschrijvingen voor zijn');
    }

    public function test_entries_in_another_event_do_not_keep_a_game(): void
    {
        $game = CompetitionGame::factory()->create();
        $old = $this->createEvent();
        $new = $this->createEvent();
        $old->competitionGames()->attach($game);
        $new->competitionGames()->attach($game);
        $this->signup($old)->competitionGames()->attach($game);

        $this->put(route('panel.events.update', $new), $this->input())->assertSessionMissing('warning');

        $this->assertSame(0, $new->competitionGames()->count());
        $this->assertSame(1, $old->competitionGames()->count());
    }

    public function test_activating_leaves_exactly_one_active_event_and_old_signups_in_place(): void
    {
        $old = $this->createEvent(['starts_at' => '2026-12-18 17:00:00', 'is_active' => true]);
        $signup = $this->signup($old);
        $new = $this->createEvent(['name' => 'Lente', 'starts_at' => '2027-04-02 17:00:00']);

        $this->post(route('panel.events.activate', $new))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('success', 'Lente - 2 april 2027 is nu de actieve editie.')
            ->assertSessionMissing('warning');

        $this->assertSame([$new->id], Event::query()->where('is_active', true)->pluck('id')->all());
        $this->assertSame($old->id, $signup->refresh()->event_id);
        $this->assertSame(1, $old->signups()->count());
        $this->assertSame(0, $new->signups()->count());
    }

    public function test_activating_a_past_event_warns_but_works(): void
    {
        $past = $this->createEvent(['starts_at' => '2027-01-14 17:00:00']);

        $this->post(route('panel.events.activate', $past))->assertSessionHas('warning');

        $this->assertTrue($past->is(app(CurrentEventService::class)->active()));
    }

    public function test_an_event_of_today_is_not_in_the_past(): void
    {
        $today = $this->createEvent(['starts_at' => '2027-01-15 09:00:00']);

        $this->post(route('panel.events.activate', $today))->assertSessionMissing('warning');
    }

    public function test_activation_is_a_post(): void
    {
        $event = $this->createEvent();

        $this->get('/panel/events/'.$event->id.'/activate')->assertMethodNotAllowed();
        $this->assertFalse($event->refresh()->is_active);
    }

    public function test_the_public_signup_goes_to_the_newly_activated_event(): void
    {
        Mail::fake();
        config(['services.recaptcha.site_key' => null, 'services.recaptcha.secret_key' => null]);
        $old = $this->createEvent(['starts_at' => '2026-12-18 17:00:00', 'is_active' => true]);
        $new = $this->createEvent(['starts_at' => '2027-04-02 17:00:00']);
        $classroom = Classroom::factory()->create(['capacity' => 1]);
        $this->signup($old, ['classroom_id' => $classroom->id, 'email' => 'jan@example.com']);

        $this->post(route('panel.events.activate', $new));
        $this->post(route('signup.store'), [
            'first_name' => 'Jan',
            'last_name' => 'Jansen',
            'student_number' => '123456',
            'email' => 'jan@example.com',
            'visitor' => '0',
            'snack_car' => '1',
            'classroom_id' => $classroom->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('signup.confirmation'));

        $this->assertSame(1, $new->signups()->count());
        $this->assertSame(1, $old->signups()->count());
    }

    public function test_signups_can_be_closed_and_opened_again(): void
    {
        $event = $this->createEvent(['name' => 'Lente', 'starts_at' => '2027-04-02 17:00:00', 'is_active' => true]);

        $this->get(route('panel.events.index'))
            ->assertSee('Inschrijving open')
            ->assertSee(route('panel.events.close', $event))
            ->assertDontSee(route('panel.events.open', $event));

        $this->post(route('panel.events.close', $event))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('success', 'De inschrijving voor Lente - 2 april 2027 is gesloten.');

        $this->assertFalse($event->refresh()->signups_open);
        $this->assertTrue($event->is_active);

        $this->get(route('panel.events.index'))
            ->assertSee('Inschrijving gesloten')
            ->assertSee(route('panel.events.open', $event))
            ->assertDontSee(route('panel.events.close', $event));

        $this->post(route('panel.events.open', $event))->assertSessionHas('success');

        $this->assertTrue($event->refresh()->signups_open);
    }

    public function test_an_event_that_is_over_has_nothing_to_open_or_close(): void
    {
        $past = $this->createEvent(['starts_at' => '2026-06-19 17:00:00']);

        $this->get(route('panel.events.index'))
            ->assertDontSee('Inschrijving open')
            ->assertDontSee('Inschrijving gesloten')
            ->assertDontSee(route('panel.events.close', $past))
            ->assertDontSee(route('panel.events.open', $past));
    }

    public function test_activating_keeps_a_closed_event_closed_and_says_so(): void
    {
        $event = $this->createEvent(['starts_at' => '2027-04-02 17:00:00', 'signups_open' => false]);

        $this->get(route('panel.events.index'))->assertSee('blijft dat totdat je haar opent');
        $this->post(route('panel.events.activate', $event));

        $this->assertTrue($event->refresh()->is_active);
        $this->assertFalse($event->signups_open);
    }

    public function test_the_form_cannot_change_whether_signups_are_open(): void
    {
        $closed = $this->createEvent(['signups_open' => false]);

        $this->put(route('panel.events.update', $closed), $this->input(['signups_open' => '1']));
        $this->post(route('panel.events.store'), $this->input(['signups_open' => '0']));

        $this->assertFalse($closed->refresh()->signups_open);
        $this->assertTrue(Event::query()->whereKeyNot($closed->id)->sole()->signups_open);
    }

    public function test_an_empty_event_can_be_deleted(): void
    {
        $event = $this->createEvent(['name' => 'Weg']);
        $game = CompetitionGame::factory()->create();
        $event->competitionGames()->attach($game);

        $this->delete(route('panel.events.destroy', $event))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($event);
        $this->assertModelExists($game);
        $this->assertDatabaseCount('competition_game_event', 0);
    }

    public function test_the_active_event_cannot_be_deleted(): void
    {
        $event = $this->createEvent(['is_active' => true]);

        $this->delete(route('panel.events.destroy', $event))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('error', 'De actieve editie kan niet worden verwijderd. Activeer eerst een andere editie.');

        $this->assertModelExists($event);
    }

    public function test_an_event_with_signups_cannot_be_deleted(): void
    {
        $event = $this->createEvent();
        $this->signup($event);

        $this->delete(route('panel.events.destroy', $event))
            ->assertSessionHas('error', 'Deze editie heeft inschrijvingen en kan daarom niet worden verwijderd.');

        $this->assertModelExists($event);
    }

    public function test_a_signup_arriving_during_the_delete_is_reported(): void
    {
        $event = $this->createEvent();
        $this->justBeforeDeletingEvents(fn () => Signup::factory()->create(['event_id' => $event->id]));

        $this->delete(route('panel.events.destroy', $event))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('error', 'Deze editie heeft inschrijvingen en kan daarom niet worden verwijderd.');

        $this->assertModelExists($event);
        $this->assertSame(1, $event->signups()->count());
    }

    public function test_an_event_activated_during_the_delete_is_kept(): void
    {
        $event = $this->createEvent();
        $this->justBeforeDeletingEvents(fn () => DB::table('events')->where('id', $event->id)->update(['is_active' => true]));

        $this->delete(route('panel.events.destroy', $event))->assertSessionHas('error');

        $this->assertModelExists($event);
    }

    public function test_names_are_escaped(): void
    {
        $event = $this->createEvent(['name' => '<script>alert(1)</script>']);
        CompetitionGame::factory()->create(['title' => '<b>Vet</b>']);

        foreach ([route('panel.events.index'), route('panel.events.edit', $event)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('<script>alert(1)</script>', false)
                ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        }

        $this->get(route('panel.events.edit', $event))
            ->assertDontSee('<b>Vet</b>', false)
            ->assertSee('&lt;b&gt;Vet&lt;/b&gt;', false);
    }

    public function test_the_overview_query_count_does_not_grow_with_the_events(): void
    {
        $this->signup($this->createEvent());
        $one = $this->queriesFor(route('panel.events.index'));

        for ($i = 0; $i < 4; $i++) {
            $this->signup($this->createEvent());
        }

        $this->assertSame($one, $this->queriesFor(route('panel.events.index')));
    }

    private function createEvent(array $attributes = []): Event
    {
        return Event::factory()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nacht van Cuijk',
            'starts_at' => '2027-04-02T17:30',
            'snack_car_price' => '7,50',
        ], $overrides);
    }

    private function justBeforeDeletingEvents(callable $callback): void
    {
        $done = false;

        DB::beforeExecuting(function (string $query) use ($callback, &$done): void {
            if (! $done && str_starts_with($query, 'delete from') && str_contains($query, 'events')) {
                $done = true;
                $callback();
            }
        });
    }

    private function queriesFor(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_activation_names_what_is_replaced(): void
    {
        $current = $this->createEvent(['is_active' => true, 'starts_at' => '2027-04-02 17:00:00', 'signups_open' => true]);
        Signup::factory()->count(2)->for($current)->create(['classroom_id' => null]);
        $this->createEvent(['starts_at' => '2027-10-01 17:00:00', 'signups_open' => false]);

        $this->get(route('panel.events.index'))
            ->assertSee('Nu actief: <strong>'.e($current->select_label).'</strong>, met 2 inschrijvingen.', false)
            ->assertSee('gaan over op de nieuwe editie')
            ->assertSee('Die van '.$current->formatted_date.' blijven bewaard bij die editie.')
            ->assertSee('De inschrijving voor deze editie is gesloten');
    }

    public function test_an_event_counts_as_past_only_after_its_end(): void
    {
        $night = $this->createEvent(['starts_at' => '2027-01-14 17:00:00', 'ends_at' => null]);

        $this->travelTo('2027-01-15 03:00:00');
        $this->assertFalse($night->hasPassed());
        $this->post(route('panel.events.activate', $night))->assertSessionMissing('warning');

        $this->travelTo('2027-01-15 07:01:00');
        $this->assertTrue($night->hasPassed());

        $night->update(['ends_at' => '2027-01-15 12:00:00']);
        $this->assertFalse($night->hasPassed());
    }

    public function test_a_new_event_starts_with_the_name_of_the_latest(): void
    {
        $this->createEvent(['name' => 'Nacht van Cuijk XL', 'starts_at' => '2026-10-02 17:00:00']);

        $this->get(route('panel.events.create'))->assertSee('value="Nacht van Cuijk XL"', false);
    }
}
