<?php

namespace Tests\Feature\Public;

use App\Models\Signup;
use App\Rules\Recaptcha;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class RecaptchaTest extends PublicTestCase
{
    public function test_successful_check_saves_the_signup(): void
    {
        $this->configureSecret();
        Http::fake(['www.google.com/*' => Http::response(['success' => true])]);
        $this->currentEvent();

        $this->post('/inschrijven', $this->signupInput(overrides: ['g-recaptcha-response' => 'token']))
            ->assertRedirect(route('signup.confirmation'));

        $this->assertSame(1, Signup::query()->count());
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
            && $request['secret'] === 'secret'
            && $request['response'] === 'token');
    }

    public function test_refused_token_saves_nothing(): void
    {
        $this->configureSecret();
        Http::fake(['www.google.com/*' => Http::response(['success' => false])]);

        $this->assertSignupRefused(['g-recaptcha-response' => 'token'], 'Vul de reCAPTCHA in');
    }

    public function test_missing_token_is_refused_without_calling_google(): void
    {
        $this->configureSecret();
        Http::fake();

        $this->assertSignupRefused([], 'Vul de reCAPTCHA in');
        Http::assertNothingSent();
    }

    public function test_unreachable_api_fails_closed(): void
    {
        $this->configureSecret();
        Http::fake(['www.google.com/*' => Http::failedConnection()]);

        $this->assertSignupRefused(['g-recaptcha-response' => 'token'], 'De reCAPTCHA kon niet gecontroleerd worden. Probeer het later opnieuw.');
    }

    public function test_server_error_of_the_api_fails_closed(): void
    {
        $this->configureSecret();
        Http::fake(['www.google.com/*' => Http::response(['success' => true], 500)]);

        $this->assertSignupRefused(['g-recaptcha-response' => 'token'], 'De reCAPTCHA kon niet gecontroleerd worden. Probeer het later opnieuw.');
    }

    public function test_competition_signup_is_checked_too(): void
    {
        $this->configureSecret();
        Http::fake(['www.google.com/*' => Http::response(['success' => false])]);
        $event = $this->currentEvent();
        $game = $this->gameFor($event);
        Signup::factory()->for($event)->create(['email' => 'jan@example.com']);

        $this->post('/competities', ['email' => 'jan@example.com', 'games' => [$game->id], 'g-recaptcha-response' => 'token'])
            ->assertSessionHasErrors(['g-recaptcha-response' => 'Vul de reCAPTCHA in']);

        $this->assertDatabaseCount('competition_game_signup', 0);
    }

    public function test_missing_secret_in_production_fails_closed(): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->assertSignupRefused(['g-recaptcha-response' => 'token'], 'De reCAPTCHA kon niet gecontroleerd worden. Probeer het later opnieuw.');
    }

    public function test_missing_secret_is_skipped_in_local_and_testing(): void
    {
        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;

            $this->assertTrue(Validator::make([], ['g-recaptcha-response' => [new Recaptcha]])->passes(), $environment);
        }
    }

    private function configureSecret(): void
    {
        config(['services.recaptcha.secret_key' => 'secret']);
    }

    /** @param array<string, mixed> $input */
    private function assertSignupRefused(array $input, string $message): void
    {
        $this->currentEvent();

        $this->post('/inschrijven', $this->signupInput(overrides: $input))
            ->assertSessionHasErrors(['g-recaptcha-response' => $message]);

        $this->assertSame(0, Signup::query()->count());
        Mail::assertNothingSent();
    }
}
