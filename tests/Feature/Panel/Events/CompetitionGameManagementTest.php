<?php

namespace Tests\Feature\Panel\Events;

use App\Models\CompetitionGame;
use App\Models\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Panel\PanelTestCase;

class CompetitionGameManagementTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs($this->panelUser());
    }

    public function test_overview_and_its_empty_state(): void
    {
        $this->get(route('panel.games.index'))->assertOk()->assertSee('Er zijn nog geen games.');

        $game = CompetitionGame::factory()->create(['title' => 'Rocket League']);

        $this->get(route('panel.games.index'))
            ->assertOk()
            ->assertSee('Rocket League')
            ->assertSee(route('panel.games.edit', $game));
    }

    public function test_a_title_and_an_image_are_required_for_a_new_game(): void
    {
        $this->post(route('panel.games.store'), ['title' => ''])->assertSessionHasErrors(['title', 'image']);

        $this->assertSame(0, CompetitionGame::query()->count());
    }

    public function test_a_failed_submit_keeps_the_title(): void
    {
        $this->followingRedirects()
            ->from(route('panel.games.create'))
            ->post(route('panel.games.store'), ['title' => 'Onthouden game'])
            ->assertSee('value="Onthouden game"', false)
            ->assertSee('Kies een afbeelding.');
    }

    public function test_a_new_game_can_be_ticked_for_an_event(): void
    {
        $event = Event::factory()->create();
        $this->post(route('panel.games.store'), ['title' => 'Rocket League', 'image' => UploadedFile::fake()->image('a.jpg')]);
        $game = CompetitionGame::query()->sole();

        $this->get(route('panel.events.edit', $event))
            ->assertSee('Rocket League')
            ->assertSee('value="'.$game->id.'"', false);

        $this->put(route('panel.events.update', $event), [
            'name' => $event->name,
            'starts_at' => '2027-04-02T17:00',
            'snack_car_price' => '7,50',
            'games' => [$game->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$game->id], $event->competitionGames()->get()->modelKeys());
    }

    public function test_a_game_that_an_event_offers_cannot_be_deleted(): void
    {
        $game = CompetitionGame::factory()->create(['title' => 'Rocket League']);
        Event::factory()->create()->competitionGames()->attach($game);

        $this->delete(route('panel.games.destroy', $game))
            ->assertRedirect(route('panel.games.index'))
            ->assertSessionHas('error', 'Rocket League kan niet worden verwijderd, omdat de game bij een editie is aangevinkt.');

        $this->assertModelExists($game);
        $this->assertDatabaseCount('competition_game_event', 1);
    }

    public function test_a_game_with_entries_cannot_be_deleted(): void
    {
        $event = Event::factory()->create();
        $game = CompetitionGame::factory()->create(['title' => 'Rocket League']);
        $this->signup($event)->competitionGames()->attach($game);

        $this->delete(route('panel.games.destroy', $game))
            ->assertSessionHas('error', 'Rocket League kan niet worden verwijderd, omdat er inschrijvingen voor zijn.');

        $this->assertModelExists($game);
        $this->assertDatabaseCount('competition_game_signup', 1);
    }

    public function test_the_message_names_every_reason_and_is_shown(): void
    {
        $event = Event::factory()->create();
        $game = CompetitionGame::factory()->create(['title' => 'Rocket League']);
        $event->competitionGames()->attach($game);
        $this->signup($event)->competitionGames()->attach($game);

        $this->followingRedirects()
            ->delete(route('panel.games.destroy', $game))
            ->assertSee('omdat er inschrijvingen voor zijn en de game bij een editie is aangevinkt.');
    }

    public function test_titles_are_escaped(): void
    {
        $game = CompetitionGame::factory()->create(['title' => '<b>Vet</b>']);

        foreach ([route('panel.games.index'), route('panel.games.edit', $game)] as $url) {
            $this->get($url)->assertDontSee('<b>Vet</b>', false)->assertSee('&lt;b&gt;Vet&lt;/b&gt;', false);
        }
    }
}
