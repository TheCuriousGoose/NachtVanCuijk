<?php

namespace Tests\Feature\Public;

use App\Models\Signup;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

class ClosedSignupTest extends PublicTestCase
{
    public function test_the_signup_page_shows_a_message_instead_of_the_form(): void
    {
        $this->currentEvent(['signups_open' => false]);

        $this->get(route('signup.create'))
            ->assertOk()
            ->assertSee('De inschrijving voor deze editie is gesloten.')
            ->assertSee(route('competitions.create'))
            ->assertDontSee('name="first_name"', false);
    }

    public function test_an_open_edition_shows_the_form(): void
    {
        $this->currentEvent();

        $this->get(route('signup.create'))
            ->assertSee('name="first_name"', false)
            ->assertDontSee('gesloten');
    }

    public function test_posting_is_refused_when_closed(): void
    {
        $this->currentEvent(['signups_open' => false]);

        foreach (['0', '1'] as $visitor) {
            $this->post(route('signup.store'), $this->signupInput(overrides: ['visitor' => $visitor]))
                ->assertRedirect(route('signup.create'))
                ->assertSessionHas('error', 'Je inschrijving is niet opgeslagen: de inschrijving is gesloten.');
        }

        $this->assertSame(0, Signup::query()->count());
        Mail::assertNothingSent();
        $this->get(route('signup.confirmation'))->assertRedirect(route('signup.create'));
    }

    public function test_closing_while_a_signup_is_being_saved_is_noticed(): void
    {
        $event = $this->currentEvent();
        $input = $this->signupInput();
        // The request is validated by now; the edition closes as the transaction starts.
        Event::listen(TransactionBeginning::class, function () use ($event): void {
            DB::table('events')->where('id', $event->id)->update(['signups_open' => false]);
        });

        $this->post(route('signup.store'), $input)
            ->assertRedirect(route('signup.create'))
            ->assertSessionHas('error');

        $this->assertSame(0, Signup::query()->count());
        Mail::assertNothingSent();
    }

    public function test_the_home_page_adapts(): void
    {
        $event = $this->currentEvent();

        $this->get(route('home'))->assertSee('Meld je snel aan!')->assertDontSee('Inschrijving gesloten');

        $event->update(['signups_open' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Inschrijving gesloten')
            ->assertDontSee('Meld je snel aan!');
    }

    public function test_competitions_stay_open_for_people_who_signed_up(): void
    {
        $event = $this->currentEvent(['signups_open' => false]);
        $game = $this->gameFor($event);
        $signup = Signup::factory()->for($event)->create(['email' => 'jan@example.com', 'classroom_id' => null]);

        $this->get(route('competitions.create'))->assertSee('name="email"', false);
        $this->post(route('competitions.store'), ['email' => 'jan@example.com', 'games' => [$game->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$game->id], $signup->competitionGames()->get()->modelKeys());
    }
}
