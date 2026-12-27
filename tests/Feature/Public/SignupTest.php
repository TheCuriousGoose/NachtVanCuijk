<?php

namespace Tests\Feature\Public;

use App\Mail\SignupConfirmation;
use App\Models\Classroom;
use App\Models\Signup;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class SignupTest extends PublicTestCase
{
    public function test_participant_signs_up_and_sees_the_confirmation(): void
    {
        $event = $this->currentEvent();
        $classroom = Classroom::factory()->create(['number' => '1.19C']);

        $this->post('/inschrijven', $this->signupInput($classroom, ['first_name' => '  Jan  ']))
            ->assertRedirect(route('signup.confirmation'))
            ->assertSessionHasNoErrors();

        $signup = Signup::query()->sole();
        $this->assertSame($event->id, $signup->event_id);
        $this->assertSame($classroom->id, $signup->classroom_id);
        $this->assertSame('Jan', $signup->first_name);
        $this->assertSame('123456', $signup->student_number);
        $this->assertFalse($signup->is_visitor);
        $this->assertTrue($signup->wants_snack_car);
        $this->assertFalse($signup->is_present);
        $this->assertFalse($signup->has_paid_snack_car);

        // A reload keeps working.
        foreach ([1, 2] as $visit) {
            $this->get('/inschrijven/bevestiging')
                ->assertOk()
                ->assertSee('Bedankt voor het inschrijven!')
                ->assertSee('We zien je graag op 5 maart 2027 vanaf 17:00');
        }
    }

    public function test_the_confirmation_page_shows_the_name_and_place_from_the_session_only(): void
    {
        $this->currentEvent();
        $classroom = Classroom::factory()->create(['number' => '1.19C']);

        $this->post('/inschrijven', $this->signupInput($classroom, ['first_name' => 'Sanne', 'last_name' => 'de Vries']))
            ->assertSessionHas('signup_ticket', ['name' => 'Sanne de Vries', 'classroom' => '1.19C']);

        $this->get('/inschrijven/bevestiging')->assertSeeInOrder(['confirmation__details', 'Sanne de Vries', '1.19C'], false);

        $this->flushSession();
        $this->get('/inschrijven/bevestiging')->assertRedirect(route('signup.create'));
    }

    public function test_classroom_field_is_visible_without_javascript(): void
    {
        $this->currentEvent();

        $this->get('/inschrijven')
            ->assertOk()
            ->assertSee('data-classroom-field', false)
            ->assertDontSee('data-classroom-field hidden', false)
            ->assertDontSee('hidden="hidden" data-classroom-field', false);
    }

    public function test_confirmation_without_a_signup_redirects_to_the_form(): void
    {
        $this->get('/inschrijven/bevestiging')->assertRedirect(route('signup.create'));
    }

    public function test_visitor_gets_no_classroom_even_when_one_is_posted(): void
    {
        $this->currentEvent();
        $full = Classroom::factory()->create(['capacity' => 0]);

        $this->post('/inschrijven', $this->signupInput($full, ['visitor' => '1', 'snack_car' => '0']))
            ->assertRedirect(route('signup.confirmation'));

        $signup = Signup::query()->sole();
        $this->assertTrue($signup->is_visitor);
        $this->assertFalse($signup->wants_snack_car);
        $this->assertNull($signup->classroom_id);
    }

    public function test_visitor_does_not_need_a_classroom(): void
    {
        $this->currentEvent();
        $input = $this->signupInput(overrides: ['visitor' => '1']);
        unset($input['classroom_id']);

        $this->post('/inschrijven', $input)->assertSessionHasNoErrors();
        $this->assertSame(1, Signup::query()->count());
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidInput(): array
    {
        return [
            'no first name' => ['first_name', '', 'Voer aub je voornaam in'],
            'long first name' => ['first_name', str_repeat('a', 256), 'Het veld voornaam mag niet meer dan 255 tekens bevatten.'],
            'first name with line break' => ['first_name', "Jan\nKlik hier", 'Het formaat van het veld voornaam is ongeldig.'],
            'first name as array' => ['first_name', ['Jan'], 'Het veld voornaam moet tekst zijn.'],
            'no last name' => ['last_name', '', 'Voer aub je achternaam in'],
            'long last name' => ['last_name', str_repeat('a', 256), 'Het veld achternaam mag niet meer dan 255 tekens bevatten.'],
            'no student number' => ['student_number', '', 'Voer je studenten nummer of postcode in'],
            'long student number' => ['student_number', str_repeat('1', 51), 'Het veld studentnummer mag niet meer dan 50 tekens bevatten.'],
            'no email' => ['email', '', 'Voer je email in'],
            'invalid email' => ['email', 'geen-adres', 'Voer een geldig Email adres in'],
            'long email' => ['email', str_repeat('a', 250).'@example.com', 'Voer een geldig Email adres in'],
            'no visitor choice' => ['visitor', '', 'Voer in of je een bezoeker bent of niet'],
            'unknown visitor choice' => ['visitor', 'misschien', 'Voer in of je een bezoeker bent of niet'],
            'no snack car choice' => ['snack_car', '', 'Maak een keuze voor de frietkar'],
            'unknown snack car choice' => ['snack_car', '2', 'Maak een keuze voor de frietkar'],
            'no classroom' => ['classroom_id', '', 'Kies een lokaal'],
            'unknown classroom' => ['classroom_id', '999999', 'Kies een lokaal uit de lijst'],
            'classroom that is no number' => ['classroom_id', '1.19C', 'Kies een lokaal uit de lijst'],
            'huge classroom number' => ['classroom_id', '99999999999999999999', 'Kies een lokaal uit de lijst'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(string $field, mixed $value, string $message): void
    {
        $this->currentEvent();

        $response = $this->from('/inschrijven')->post('/inschrijven', $this->signupInput(overrides: [$field => $value]));

        $response->assertRedirect('/inschrijven')->assertSessionHasErrors($field);
        // A too long address can break more than one rule; the message only has to be Dutch.
        if (! ($field === 'email' && strlen($value) > 255)) {
            $this->assertSame($message, session('errors')->first($field));
        }
        $this->assertSame(0, Signup::query()->count());
        Mail::assertNothingSent();
    }

    public function test_input_is_kept_after_a_validation_error(): void
    {
        $this->currentEvent();
        $classroom = Classroom::factory()->create();

        $html = $this->followingRedirects()
            ->from('/inschrijven')
            ->post('/inschrijven', $this->signupInput($classroom, ['email' => 'fout', 'last_name' => 'Van \'t Hof']))
            ->assertOk()
            ->assertSee('Voer een geldig Email adres in')
            ->assertSee('value="Van &#039;t Hof"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/name="classroom_id" value="'.$classroom->id.'" data-place="[^"]*"\s+checked/', $html);
    }

    public function test_email_can_sign_up_once_per_edition(): void
    {
        $event = $this->currentEvent();
        Signup::factory()->for($event)->create(['email' => 'Jan@Example.com']);

        $this->post('/inschrijven', $this->signupInput())
            ->assertSessionHasErrors(['email' => 'Dit e-mailadres is al ingeschreven voor deze editie.']);

        $this->assertSame(1, Signup::query()->count());
        Mail::assertNothingSent();
    }

    public function test_email_of_an_older_edition_can_sign_up_again(): void
    {
        $event = $this->currentEvent();
        Signup::factory()->for($this->olderEvent())->create(['email' => 'jan@example.com']);

        $this->post('/inschrijven', $this->signupInput())->assertSessionHasNoErrors();

        $this->assertSame(1, $event->signups()->count());
        $this->assertSame(2, Signup::query()->count());
    }

    public function test_full_classroom_is_refused(): void
    {
        $event = $this->currentEvent();
        $classroom = Classroom::factory()->create(['capacity' => 1]);
        Signup::factory()->for($event)->for($classroom)->create();

        $this->post('/inschrijven', $this->signupInput($classroom))
            ->assertSessionHasErrors(['classroom_id' => 'Dit lokaal is vol. Kies een ander lokaal.']);

        $this->assertSame(1, Signup::query()->count());
        Mail::assertNothingSent();
    }

    public function test_capacity_is_counted_per_edition(): void
    {
        $event = $this->currentEvent();
        $classroom = Classroom::factory()->create(['capacity' => 1]);
        Signup::factory()->count(3)->for($this->olderEvent())->for($classroom)->create();

        $this->post('/inschrijven', $this->signupInput($classroom))->assertSessionHasNoErrors();
        $this->post('/inschrijven', $this->signupInput($classroom, ['email' => 'piet@example.com']))
            ->assertSessionHasErrors('classroom_id');

        $this->assertSame(1, $event->signups()->count());
    }

    public function test_signing_up_without_an_event_shows_a_message(): void
    {
        $this->post('/inschrijven', $this->signupInput())->assertRedirect(route('signup.create'));

        $this->get('/inschrijven')->assertSee('Inschrijven kan zodra de datum bekend is.');
        $this->assertSame(0, Signup::query()->count());
        Mail::assertNothingSent();
    }

    public function test_confirmation_mail(): void
    {
        $this->currentEvent();
        $classroom = Classroom::factory()->create(['number' => '1.19C']);

        $this->post('/inschrijven', $this->signupInput($classroom));

        Mail::assertSent(SignupConfirmation::class, function (SignupConfirmation $mail): bool {
            $mail->assertTo('jan@example.com', 'Jan Jansen');
            $mail->assertHasSubject('Nacht van Cuijk - Inschrijving');

            foreach (['Beste, Jan Jansen', 'Bedankt dat je je hebt ingeschreven', '5 maart 2027', '17:00', 'Jan van Cuijkstraat 52, 5431 GC Cuijk. In lokaal 1.19C.', '7,50', 'Team Nacht van Cuijk'] as $text) {
                $mail->assertSeeInHtml($text, false);
            }

            foreach (['Beste, Jan Jansen', 'Graag zien wij jou op 5 maart 2027 vanaf 17:00 uur', 'In lokaal 1.19C.', 'frietkar van € 7,50?', 'https://discord.gg/3zhYPS3gZM', 'https://nachtvancuijk.nl', 'info@denachtvancuijk.nl'] as $text) {
                $mail->assertSeeInText($text);
            }

            foreach (['href="https://discord.gg/3zhYPS3gZM"', 'href="https://nachtvancuijk.nl"', 'href="mailto:info@denachtvancuijk.nl"'] as $link) {
                $mail->assertSeeInHtml($link, false);
            }

            return true;
        });
    }

    public function test_confirmation_mail_without_classroom_and_snack_car(): void
    {
        $this->currentEvent();

        $this->post('/inschrijven', $this->signupInput(overrides: ['visitor' => '1', 'snack_car' => '0']));

        Mail::assertSent(SignupConfirmation::class, function (SignupConfirmation $mail): bool {
            $mail->assertDontSeeInHtml('lokaal');
            $mail->assertDontSeeInHtml('frietkar');
            $mail->assertDontSeeInText('lokaal');
            $mail->assertDontSeeInText('frietkar');
            $mail->assertSeeInText('5431 GC Cuijk.');

            return true;
        });
    }

    public function test_confirmation_mail_escapes_names(): void
    {
        $this->currentEvent();

        $this->post('/inschrijven', $this->signupInput(overrides: ['first_name' => '<b>Jan</b>', 'last_name' => 'van \'t Hof']));

        Mail::assertSent(SignupConfirmation::class, function (SignupConfirmation $mail): bool {
            $mail->assertSeeInHtml('&lt;b&gt;Jan&lt;/b&gt; van &#039;t Hof', false);
            $mail->assertDontSeeInHtml('<b>Jan</b>', false);
            // Plain text is not HTML, so no entities there.
            $mail->assertSeeInText('<b>Jan</b> van \'t Hof');

            return true;
        });
    }

    public function test_mail_failure_keeps_the_signup_and_logs_no_personal_data(): void
    {
        $this->currentEvent();
        Mail::shouldReceive('to->send')->once()->andThrow(new RuntimeException('550 jan@example.com Jan Jansen rejected'));
        Log::spy();

        $this->post('/inschrijven', $this->signupInput())->assertRedirect(route('signup.confirmation'));

        $signup = Signup::query()->sole();
        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $context['signup_id'] === $signup->id
                && ! preg_match('/jan|123456/i', $message.json_encode($context)),
        );
    }

    public function test_posting_the_form_is_throttled(): void
    {
        $this->currentEvent();

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->post('/inschrijven', [])->assertSessionHasErrors('first_name');
        }

        $this->post('/inschrijven', $this->signupInput())
            ->assertRedirect(route('signup.create'))
            ->assertSessionHas('error')
            ->assertSessionHasInput('first_name', 'Jan');

        $this->assertSame(0, Signup::query()->count());
        $this->get('/inschrijven')->assertSee('Je hebt dit formulier te vaak verstuurd.');

        $this->travel(61)->seconds();
        $this->post('/inschrijven', $this->signupInput(overrides: ['email' => 'later@example.com']))
            ->assertRedirect(route('signup.confirmation'));
    }
}
