<?php

namespace Tests\Feature\Public;

use App\Models\Signup;

class CompetitionTest extends PublicTestCase
{
    public function test_signed_up_email_joins_competitions(): void
    {
        $event = $this->currentEvent();
        $first = $this->gameFor($event, 'Valorant');
        $second = $this->gameFor($event, 'CS2');
        $signup = Signup::factory()->for($event)->create(['email' => 'Jan@Example.com']);

        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [$first->id, $second->id, $first->id]])
            ->assertRedirect(route('competitions.create'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Je hebt je aangemeld voor de competitie!');

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $signup->competitionGames()->pluck('competition_games.id')->all());
        $this->get('/competitions')->assertSee('Je hebt je aangemeld voor de competitie!');
    }

    public function test_signing_up_twice_adds_no_duplicates_and_keeps_earlier_games(): void
    {
        $event = $this->currentEvent();
        $first = $this->gameFor($event, 'Valorant');
        $second = $this->gameFor($event, 'CS2');
        $signup = Signup::factory()->for($event)->create(['email' => 'jan@example.com']);

        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [$first->id]]);
        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [$first->id]])->assertSessionHasNoErrors();
        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [$second->id]]);

        $this->assertSame(2, $signup->competitionGames()->count());
    }

    public function test_email_without_a_signup_is_refused(): void
    {
        $event = $this->currentEvent();
        $game = $this->gameFor($event);

        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [$game->id]])
            ->assertSessionHasErrors(['email' => 'Meld je eerst aan voor Nacht van Cuijk voordat je jezelf aanmeldt voor een competitie']);

        $this->assertDatabaseCount('competition_game_signup', 0);
    }

    public function test_signup_of_an_older_edition_does_not_count(): void
    {
        $event = $this->currentEvent();
        $game = $this->gameFor($event);
        Signup::factory()->for($this->olderEvent())->create(['email' => 'jan@example.com']);

        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [$game->id]])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('competition_game_signup', 0);
    }

    public function test_game_of_another_edition_is_refused(): void
    {
        $event = $this->currentEvent();
        $current = $this->gameFor($event, 'Valorant');
        $old = $this->gameFor($this->olderEvent(), 'Oude Game');
        Signup::factory()->for($event)->create(['email' => 'jan@example.com']);

        $this->from('/competitions')
            ->post('/competitions', ['email' => 'jan@example.com', 'games' => [$current->id, $old->id]])
            ->assertRedirect('/competitions')
            ->assertSessionHasErrors(['games.1' => 'Deze game hoort niet bij deze editie']);

        $this->assertDatabaseCount('competition_game_signup', 0);
    }

    public function test_refused_game_is_explained_on_the_page(): void
    {
        $event = $this->currentEvent();
        $this->gameFor($event, 'Valorant');
        $old = $this->gameFor($this->olderEvent(), 'Oude Game');
        Signup::factory()->for($event)->create(['email' => 'jan@example.com']);

        $this->followingRedirects()
            ->from('/competitions')
            ->post('/competitions', ['email' => 'jan@example.com', 'games' => [$old->id]])
            ->assertSee('Deze game hoort niet bij deze editie');
    }

    public function test_invalid_input_is_rejected(): void
    {
        $event = $this->currentEvent();
        $game = $this->gameFor($event);
        Signup::factory()->for($event)->create(['email' => 'jan@example.com']);

        $cases = [
            [['games' => [$game->id]], 'email', 'Voer je email in'],
            [['email' => 'fout', 'games' => [$game->id]], 'email', 'Voer een geldig Email adres in'],
            [['email' => 'jan@example.com'], 'games', 'Selecteer minimaal 1 game'],
            [['email' => 'jan@example.com', 'games' => []], 'games', 'Selecteer minimaal 1 game'],
            [['email' => 'jan@example.com', 'games' => (string) $game->id], 'games', 'Selecteer minimaal 1 game'],
            [['email' => 'jan@example.com', 'games' => ['abc']], 'games.0', 'Deze game hoort niet bij deze editie'],
            [['email' => 'jan@example.com', 'games' => [[$game->id]]], 'games.0', 'Deze game hoort niet bij deze editie'],
            [['email' => 'jan@example.com', 'games' => [999999]], 'games.0', 'Deze game hoort niet bij deze editie'],
        ];

        foreach ($cases as [$input, $field, $message]) {
            $this->from('/competitions')->post('/competitions', $input)->assertSessionHasErrors([$field => $message]);
            $this->flushSession();
        }

        $this->assertDatabaseCount('competition_game_signup', 0);
    }

    public function test_input_is_kept_after_a_validation_error(): void
    {
        $event = $this->currentEvent();
        $game = $this->gameFor($event);

        $this->followingRedirects()
            ->from('/competitions')
            ->post('/competitions', ['email' => 'onbekend@example.com', 'games' => [$game->id]])
            ->assertSee('value="onbekend@example.com"', false)
            ->assertSee('value="'.$game->id.'" checked', false);
    }

    public function test_posting_without_an_event_shows_a_message(): void
    {
        $this->post('/competitions', ['email' => 'jan@example.com', 'games' => [1]])
            ->assertRedirect(route('competitions.create'));

        $this->get('/competitions')->assertSee('Aanmelden voor competities kan zodra de datum bekend is.');
    }

    public function test_posting_the_form_is_throttled(): void
    {
        $this->currentEvent();

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->post('/competitions', [])->assertSessionHasErrors('email');
        }

        $this->post('/competitions', ['email' => 'jan@example.com'])
            ->assertRedirect(route('competitions.create'))
            ->assertSessionHas('error');
    }
}
