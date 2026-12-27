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

    private function game(string $title): CompetitionGame
    {
        return CompetitionGame::factory()->create(['title' => $title]);
    }

    /** @return list<string> */
    private function headers(TestResponse $response): array
    {
        return $this->xpathTexts($response, '//table[contains(@class, "panel-table__table")]/thead/tr/th');
    }

    /** @return list<string> */
    private function xpathTexts(TestResponse $response, string $query): array
    {
        $document = new \DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());
        libxml_clear_errors();

        $nodes = (new \DOMXPath($document))->query($query);

        return array_map(fn ($node) => trim($node->textContent), iterator_to_array($nodes, false));
    }

    public function test_shows_a_column_per_game_of_the_edition_and_games_with_entries(): void
    {
        $event = $this->activeEvent();
        $offered = $this->game('Offered');
        $withEntries = $this->game('Entries only');
        $other = $this->game('Other edition');
        $event->competitionGames()->attach([$offered->getKey()]);
        $otherEvent = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);
        $otherEvent->competitionGames()->attach([$other->getKey()]);

        $entry = $this->signup($event, ['first_name' => 'Deelnemer']);
        $entry->competitionGames()->attach([$offered->getKey(), $withEntries->getKey()]);

        $response = $this->list();

        $response->assertOk();
        $this->assertSame(
            [$offered->getKey(), $withEntries->getKey()],
            $response->viewData('games')->pluck('id')->all(),
        );
        $this->assertSame(
            ['Id', 'Voornaam', 'Achternaam', 'Email', 'Klaslokaal', 'Offered', 'Entries only'],
            $this->headers($response),
        );
        $this->assertSame(['Ja', 'Ja'], array_slice($this->xpathTexts($response, '//tbody/tr/td[@data-label="Offered" or @data-label="Entries only"]'), 0, 2));
    }

    public function test_only_signups_with_at_least_one_game_of_the_edition_are_listed(): void
    {
        $event = $this->activeEvent();
        $game = $this->game('Quiz');
        $event->competitionGames()->attach([$game->getKey()]);

        $entry = $this->signup($event, ['first_name' => 'Mee']);
        $entry->competitionGames()->attach([$game->getKey()]);
        $this->signup($event, ['first_name' => 'Geen']);

        $response = $this->list();

        $this->assertSame([$entry->getKey()], $response->viewData('entries')->pluck('id')->all());
        $this->assertSame(['Ja'], $this->xpathTexts($response, '//tbody/tr/td[@data-label="Quiz"]'));
    }

    public function test_ja_and_nee_per_game(): void
    {
        $event = $this->activeEvent();
        $first = $this->game('Eerste');
        $second = $this->game('Tweede');
        $event->competitionGames()->attach([$first->getKey(), $second->getKey()]);

        $entry = $this->signup($event);
        $entry->competitionGames()->attach([$second->getKey()]);
        $this->signup($event)->competitionGames()->attach([$first->getKey()]);

        $response = $this->list();

        $this->assertSame(['Nee', 'Ja'], $this->xpathTexts($response, '//tbody/tr[1]/td[@data-label="Eerste" or @data-label="Tweede"]'));
        $this->assertSame(['Ja', 'Nee'], $this->xpathTexts($response, '//tbody/tr[2]/td[@data-label="Eerste" or @data-label="Tweede"]'));
    }

    public function test_default_is_the_active_edition(): void
    {
        $current = $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);
        $game = $this->game('Spel');
        $current->competitionGames()->attach([$game->getKey()]);
        $older->competitionGames()->attach([$game->getKey()]);

        $this->signup($current, ['first_name' => 'Nu'])->competitionGames()->attach([$game->getKey()]);
        $this->signup($older, ['first_name' => 'Vorig'])->competitionGames()->attach([$game->getKey()]);

        $response = $this->list();

        $this->assertSame(['Nu'], $response->viewData('entries')->pluck('first_name')->all());
        $response->assertSee('<option value="'.$current->getKey().'" selected>', false);
    }

    public function test_an_older_edition_can_be_chosen(): void
    {
        $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);
        $game = $this->game('Oud spel');
        $older->competitionGames()->attach([$game->getKey()]);
        $this->signup($older, ['first_name' => 'Vorig'])->competitionGames()->attach([$game->getKey()]);

        $response = $this->list(['event' => $older->getKey()]);

        $this->assertSame(['Vorig'], $response->viewData('entries')->pluck('first_name')->all());
        $this->assertSame(['Oud spel'], $response->viewData('games')->pluck('title')->all());
    }

    public function test_without_active_edition_the_latest_is_shown(): void
    {
        $older = Event::factory()->create(['starts_at' => now()->subMonths(6), 'is_active' => false]);
        $latest = Event::factory()->create(['starts_at' => now()->addMonths(6), 'is_active' => false]);
        $older->competitionGames()->attach([$this->game('Oud')->getKey()]);
        $game = $this->game('Nieuw');
        $latest->competitionGames()->attach([$game->getKey()]);

        $response = $this->list();

        $this->assertSame(['Nieuw'], $response->viewData('games')->pluck('title')->all());
    }

    public function test_unknown_edition_redirects_with_a_message(): void
    {
        $this->activeEvent();

        $this->list(['event' => 999999])
            ->assertRedirect(route('panel.competitions.index'))
            ->assertSessionHasErrors('filters');
    }

    public function test_pages_render_without_event_and_without_entries(): void
    {
        $this->list()->assertOk()->assertSee('Er is nog geen editie aangemaakt.');

        $event = $this->activeEvent();
        $this->list()->assertOk()->assertSee('Nog geen aanmeldingen voor de competities.');

        $event->competitionGames()->attach([$this->game('Leeg')->getKey()]);
        $this->list()->assertOk()->assertSee('Nog geen aanmeldingen voor de competities.');
    }

    public function test_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $event = $this->activeEvent();
        $games = collect(range(1, 3))->map(fn ($i) => $this->game('Spel '.$i));
        $event->competitionGames()->attach($games->pluck('id')->all());
        $user = $this->panelUser();

        $this->signup($event)->competitionGames()->attach($games->first());

        DB::enableQueryLog();
        $this->actingAs($user)->get(route('panel.competitions.index'))->assertOk();
        $fewRows = count(DB::getQueryLog());

        for ($i = 0; $i < 10; $i++) {
            $this->signup($event)->competitionGames()->attach($games->random());
        }

        DB::flushQueryLog();
        $this->get(route('panel.competitions.index'))->assertOk();
        $manyRows = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($fewRows, $manyRows);
    }
}
