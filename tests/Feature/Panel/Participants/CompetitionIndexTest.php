<?php

namespace Tests\Feature\Panel\Participants;

use App\Models\CompetitionGame;
use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Panel\PanelTestCase;

class CompetitionIndexTest extends PanelTestCase
{
    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->panelUser())->get(route('panel.competitions.index', $query));
    }

    private function game(string $title, ?Event $offeredBy = null): CompetitionGame
    {
        $game = CompetitionGame::factory()->create(['title' => $title]);
        $offeredBy?->competitionGames()->attach($game->getKey());

        return $game;
    }

    private function entrant(Event $event, CompetitionGame $game, string $firstName)
    {
        $signup = $this->signup($event, ['first_name' => $firstName, 'last_name' => 'Smit']);
        $signup->competitionGames()->attach($game->getKey());

        return $signup;
    }

    /** @return list<string> */
    private function players(TestResponse $response): array
    {
        return $response->viewData('players')->pluck('first_name')->all();
    }

    public function test_each_game_has_its_own_list_with_a_count(): void
    {
        $event = $this->activeEvent();
        $fifa = $this->game('Voetbal', $event);
        $racing = $this->game('Race', $event);
        $this->entrant($event, $fifa, 'Zoe');
        $this->entrant($event, $fifa, 'Anna');
        $this->entrant($event, $racing, 'Bram');
        $this->signup($event, ['first_name' => 'Kijker']);

        $first = $this->list();

        $first->assertOk()->assertSee('Voetbal (2)')->assertSee('Race (1)');
        $this->assertSame(['Anna', 'Zoe'], $this->players($first));
        $this->assertSame(['Bram'], $this->players($this->list(['game' => $racing->getKey()])));
    }

    public function test_games_are_those_of_the_edition_and_those_with_entries(): void
    {
        $event = $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);
        $offered = $this->game('Offered', $event);
        $withEntries = $this->game('Entries only');
        $other = $this->game('Other edition', $older);
        $this->entrant($event, $withEntries, 'Mee');
        $this->entrant($older, $offered, 'Vorig');

        $response = $this->list();

        $this->assertSame([$offered->getKey(), $withEntries->getKey()], $response->viewData('games')->pluck('id')->all());
        $this->assertSame([0, 1], $response->viewData('games')->pluck('players_count')->all());
        $this->assertSame([$other->getKey()], array_values(array_diff($this->list(['event' => $older->getKey()])->viewData('games')->pluck('id')->all(), [$offered->getKey()])));
    }

    public function test_an_older_edition_can_be_looked_at(): void
    {
        $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);
        $game = $this->game('Oud spel', $older);
        $this->entrant($older, $game, 'Vorig');

        $response = $this->list(['event' => $older->getKey()]);

        $this->assertSame(['Vorig'], $this->players($response));
        $response->assertSee('Je bekijkt '.$older->select_label.', niet de editie waarin je werkt.')
            ->assertDontSee('<select class="panel-filter-select', false);
    }

    public function test_unknown_edition_redirects_with_a_message(): void
    {
        $this->activeEvent();

        $this->list(['event' => 999999])
            ->assertRedirect(route('panel.competitions.index'))
            ->assertSessionHasErrors('filters');
    }

    public function test_the_list_is_paginated(): void
    {
        $event = $this->activeEvent();
        $game = $this->game('Druk', $event);
        for ($i = 0; $i < 55; $i++) {
            $this->entrant($event, $game, 'Gast'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }

        $page = $this->list(['game' => $game->getKey(), 'page' => 2]);

        $this->assertSame(55, $page->viewData('players')->total());
        $this->assertSame(['Gast50', 'Gast51', 'Gast52', 'Gast53', 'Gast54'], $this->players($page));
    }

    public function test_somebody_can_be_added_to_a_game(): void
    {
        $event = $this->activeEvent();
        $game = $this->game('Quiz', $event);
        $in = $this->entrant($event, $game, 'Al');
        $out = $this->signup($event, ['first_name' => 'Nog', 'last_name' => 'Niet']);

        $this->assertSame([$out->getKey()], array_keys($this->list()->viewData('candidates')));

        $this->post(route('panel.competitions.entries.store', $game), ['signup_id' => $out->getKey()])
            ->assertRedirect(route('panel.competitions.index', ['event' => $event->getKey(), 'game' => $game->getKey()]))
            ->assertSessionHas('success', 'Nog Niet doet mee aan Quiz.');
        $this->post(route('panel.competitions.entries.store', $game), ['signup_id' => $in->getKey()]);

        $this->assertSame(2, $game->signups()->count());
    }

    public function test_an_unknown_signup_or_a_game_of_another_edition_is_refused(): void
    {
        $event = $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);
        $foreign = $this->game('Vreemd', $older);
        $signup = $this->signup($event);
        $this->actingAs($this->panelUser());

        $this->post(route('panel.competitions.entries.store', $foreign), ['signup_id' => $signup->getKey()])->assertNotFound();
        $this->post(route('panel.competitions.entries.store', $foreign), ['signup_id' => 999999])
            ->assertSessionHasErrors(['signup_id' => 'Kies iemand uit de lijst.']);

        $this->assertSame(0, $foreign->signups()->count());
    }

    public function test_an_entry_can_be_removed_without_touching_the_signup_or_other_games(): void
    {
        $event = $this->activeEvent();
        $quiz = $this->game('Quiz', $event);
        $race = $this->game('Race', $event);
        $signup = $this->entrant($event, $quiz, 'Mila');
        $signup->competitionGames()->attach($race->getKey());

        $this->actingAs($this->panelUser())
            ->delete(route('panel.competitions.entries.destroy', ['game' => $quiz, 'signup' => $signup]))
            ->assertRedirect(route('panel.competitions.index', ['event' => $event->getKey(), 'game' => $quiz->getKey()]))
            ->assertSessionHas('success', 'Mila Smit doet niet meer mee aan Quiz.');

        $this->assertSame([$race->getKey()], $signup->fresh()->competitionGames->modelKeys());
    }

    public function test_guests_cannot_change_entries(): void
    {
        $event = $this->activeEvent();
        $game = $this->game('Quiz', $event);
        $signup = $this->entrant($event, $game, 'Mila');

        $this->delete(route('panel.competitions.entries.destroy', ['game' => $game, 'signup' => $signup]))->assertRedirect(route('panel.login'));

        $this->assertSame(1, $game->signups()->count());
    }

    public function test_pages_render_without_edition_games_or_entries(): void
    {
        $this->list()->assertOk()->assertSee('Er is nog geen editie aangemaakt.');

        $event = $this->activeEvent();
        $this->list()->assertOk()->assertSee('Deze editie heeft geen games.');

        $this->game('Leeg', $event);
        $this->list()->assertOk()->assertSee('Nog niemand doet mee.');
    }

    public function test_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $event = $this->activeEvent();
        $game = $this->game('Spel', $event);
        $this->entrant($event, $game, 'Een');
        $this->signup($event);
        $this->list();

        DB::enableQueryLog();
        $this->app->forgetScopedInstances();
        $this->list()->assertOk();
        $fewRows = count(DB::getQueryLog());

        for ($i = 0; $i < 10; $i++) {
            $this->entrant($event, $game, 'Speler'.$i);
            $this->signup($event);
        }

        DB::flushQueryLog();
        $this->app->forgetScopedInstances();
        $this->list()->assertOk();
        $manyRows = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($fewRows, $manyRows);
    }
}
