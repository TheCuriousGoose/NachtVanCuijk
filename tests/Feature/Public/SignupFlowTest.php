<?php

namespace Tests\Feature\Public;

use App\Mail\SignupConfirmation;
use App\Models\Classroom;
use App\Models\Signup;
use App\Services\Participants\Signups;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use RuntimeException;

class SignupFlowTest extends PublicTestCase
{
    public function test_a_failed_signup_puts_one_message_in_focus(): void
    {
        $this->currentEvent();

        $this->followingRedirects()->from('/signup')->post('/signup', [])
            ->assertSee('class="alert alert--error form-alert" tabindex="-1" autofocus="autofocus"', false)
            ->assertSee('Je inschrijving is niet verstuurd. Kijk bij de velden met een melding.');

        $this->get('/signup')->assertDontSee('Je inschrijving is niet verstuurd');
    }

    public function test_what_you_come_to_do_is_a_choice_of_two_radios(): void
    {
        $this->currentEvent();

        $this->get('/signup')
            ->assertSeeInOrder(['Wat kom je doen?', 'Meedoen', 'Alleen kijken'])
            ->assertSee('type="radio" id="visitor-0" name="visitor" value="0"', false)
            ->assertSee('type="radio" id="visitor-1" name="visitor" value="1"', false)
            // Nothing is chosen for the visitor.
            ->assertDontSee('data-visitor-choice required'."\n".'checked', false)
            ->assertDontSee('<select name="visitor"', false);

        $html = $this->followingRedirects()->from('/signup')
            ->post('/signup', $this->signupInput(overrides: ['visitor' => '1', 'email' => 'fout']))
            ->getContent();
        $this->assertMatchesRegularExpression('/name="visitor" value="1" data-visitor-choice required\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="visitor" value="0" data-visitor-choice required\s+checked/', $html);
    }

    public function test_the_same_form_twice_is_one_signup_one_mail_and_the_confirmation(): void
    {
        $this->currentEvent();
        $classroom = Classroom::factory()->create(['capacity' => 1]);
        $input = $this->signupInput($classroom);

        $this->post('/signup', $input)->assertRedirect(route('signup.confirmation'));
        // The room is full and the address taken by now.
        $this->post('/signup', $input)->assertRedirect(route('signup.confirmation'))->assertSessionHasNoErrors();

        $this->assertSame(1, Signup::query()->count());
        Mail::assertSentCount(1);
        $this->get('/signup/confirmation')->assertOk()->assertSee('Jan Jansen');
    }

    public function test_something_else_from_the_same_address_is_still_refused(): void
    {
        $this->currentEvent();
        $input = $this->signupInput();
        $this->post('/signup', $input);

        $this->post('/signup', ['first_name' => 'Piet'] + $input)->assertSessionHasErrors(['email' => Signups::DUPLICATE_EMAIL]);

        // Past the double tap window.
        $this->travel(3)->minutes();
        $this->post('/signup', $input)->assertSessionHasErrors(['email' => Signups::DUPLICATE_EMAIL]);
        $this->assertSame(1, Signup::query()->count());
    }

    public function test_a_removed_signup_can_be_made_again_with_the_same_form(): void
    {
        $this->currentEvent();
        $input = $this->signupInput();
        $this->post('/signup', $input);
        Signup::query()->delete();

        $this->post('/signup', $input)->assertRedirect(route('signup.confirmation'));

        $this->assertSame(1, Signup::query()->count());
    }

    public function test_requests_of_one_browser_wait_for_each_other(): void
    {
        // Without this the second tap reads the session before the first has written it.
        $this->assertSame(30, Route::getRoutes()->getByName('signup.store')->locksFor());
    }

    public function test_the_edition_must_still_be_on_the_website_when_the_signup_is_written(): void
    {
        $event = $this->currentEvent();
        $stale = $event->fresh();
        $this->olderEvent()->activate();

        $this->assertNull(app(Signups::class)->register($stale, $this->signupInput(), false));
        $this->assertSame(0, Signup::query()->count());
    }

    public function test_the_confirmation_is_readable_for_half_an_hour(): void
    {
        $this->currentEvent();
        $this->post('/signup', $this->signupInput());

        $this->travel(29)->minutes();
        $this->get('/signup/confirmation')->assertOk()->assertSee('Jan Jansen');

        $this->travel(2)->minutes();
        $this->get('/signup/confirmation')->assertRedirect(route('signup.create'))->assertSessionMissing('signup_ticket');
    }

    public function test_the_confirmation_says_what_to_do_next(): void
    {
        $event = $this->currentEvent();
        $this->gameFor($event);
        $this->post('/signup', $this->signupInput());

        $this->get('/signup/confirmation')
            ->assertSeeInOrder(['Frietkar', 'Ja, neem € 7,50 contant mee', 'E-mailadres', 'jan@example.com'])
            ->assertSee('href="'.route('competitions.create').'" class="button button--large"', false)
            ->assertSee('href="'.route('calendar', $event).'"', false)
            ->assertSee('href="https://www.google.com/maps/dir/?api=1&amp;destination=Koning%20Willem%201%20College%2C%20Jan%20van%20Cuijkstraat%2052%2C%205431%20GC%20Cuijk"', false)
            ->assertDontSee('kon niet worden verstuurd');
    }

    public function test_without_games_there_is_no_button_to_the_competitions(): void
    {
        $this->currentEvent();
        $this->post('/signup', $this->signupInput());

        $this->get('/signup/confirmation')->assertDontSee('Aanmelden voor competities');
    }

    public function test_the_confirmation_is_honest_when_the_mail_failed(): void
    {
        $this->currentEvent();
        Mail::shouldReceive('to->send')->andThrow(new RuntimeException('down'));

        $this->post('/signup', $this->signupInput());

        $this->get('/signup/confirmation')->assertSee('De bevestigingsmail kon niet worden verstuurd. Je inschrijving is wel opgeslagen.');
    }

    public function test_the_calendar_file_has_the_right_moment_and_ends_the_next_day(): void
    {
        $event = $this->currentEvent(['starts_at' => '2027-03-05 17:00:00', 'name' => 'Nacht; van, Cuijk']);

        $response = $this->get(route('calendar', $event))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');

        $file = $response->getContent();
        // Winter time: UTC+1.
        $this->assertStringContainsString("\r\nDTSTART:20270305T160000Z\r\n", $file);
        $this->assertStringContainsString("\r\nDTEND:20270306T060000Z\r\n", $file);
        $this->assertStringContainsString("\r\nSUMMARY:Nacht\\; van\\, Cuijk\r\n", $file);
        $this->assertStringContainsString("\r\nLOCATION:Koning Willem 1 College\\, Jan van Cuijkstraat 52\\, 5431", $file);

        foreach (explode("\r\n", $file) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
    }

    public function test_the_calendar_follows_summer_time_and_a_written_end(): void
    {
        $event = $this->currentEvent(['starts_at' => '2027-06-25 17:00:00', 'ends_at' => '2027-06-26 09:30:00']);

        $this->get(route('calendar', $event))
            ->assertSee('DTSTART:20270625T150000Z', false)
            ->assertSee('DTEND:20270626T073000Z', false);
    }

    public function test_only_the_edition_on_the_website_has_a_calendar_file(): void
    {
        $this->currentEvent();

        $this->get(route('calendar', $this->olderEvent()))->assertNotFound();
        $this->get('/calendar/abc.ics')->assertNotFound();
    }

    public function test_the_mail_holds_the_same_next_steps_and_the_snack_car_choice(): void
    {
        $event = $this->currentEvent();
        $this->gameFor($event);

        $this->post('/signup', $this->signupInput());

        Mail::assertSent(SignupConfirmation::class, function (SignupConfirmation $mail) use ($event): bool {
            foreach ([route('calendar', $event), route('competitions.create'), 'https://www.google.com/maps/dir/?api=1&destination=Koning%20Willem'] as $url) {
                $mail->assertSeeInText($url);
                $mail->assertSeeInHtml('href="'.e($url), false);
            }

            $mail->assertSeeInText('Je hebt gekozen voor de frietkar (€ 7,50). Neem dit contant mee als je gaat inchecken!');

            return true;
        });
    }

    public function test_the_competitions_message_is_in_focus_and_leads_to_the_signup(): void
    {
        $event = $this->currentEvent();
        $game = $this->gameFor($event);

        $this->followingRedirects()->from('/competitions')
            ->post('/competitions', ['email' => 'onbekend@example.com', 'games' => [$game->id]])
            ->assertSee('class="alert alert--error form-alert" tabindex="-1" autofocus="autofocus"', false)
            ->assertSee('<a href="'.route('signup.create').'">Meld je eerst aan</a> voor Nacht van Cuijk', false);

        $event->update(['signups_open' => false]);

        $this->followingRedirects()->from('/competitions')
            ->post('/competitions', ['email' => 'onbekend@example.com', 'games' => [$game->id]])
            ->assertSee('Meld je eerst aan voor Nacht van Cuijk')
            ->assertDontSee('<a href="'.route('signup.create').'">Meld je eerst aan</a>', false);
    }

    public function test_the_competitions_success_names_only_what_was_chosen_now(): void
    {
        $event = $this->currentEvent();
        $earlier = $this->gameFor($event, 'Valorant');
        $now = $this->gameFor($event, 'Rocket League');
        Signup::factory()->for($event)->create(['email' => 'jan@example.com'])->competitionGames()->attach($earlier);

        $this->followingRedirects()->from('/competitions')
            ->post('/competitions', ['email' => 'jan@example.com', 'games' => [$now->id]])
            ->assertSee('Je hebt je aangemeld voor Rocket League!')
            ->assertSee('class="alert alert--success form-alert" tabindex="-1" autofocus="autofocus"', false)
            ->assertDontSee('voor Valorant')
            ->assertDontSee('Valorant en');
    }
}
