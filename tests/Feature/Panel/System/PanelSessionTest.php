<?php

namespace Tests\Feature\Panel\System;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Feature\Panel\PanelTestCase;

class PanelSessionTest extends PanelTestCase
{
    private const NOT_SAVED = 'Je was uitgelogd. Wat je net verstuurde is niet opgeslagen. Log opnieuw in.';

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.lifetime' => 120, 'session.panel_lifetime' => 720]);
    }

    private function cookie(TestResponse $response, string $name): Cookie
    {
        $cookie = $response->getCookie($name, false);
        $this->assertNotNull($cookie, "No cookie {$name}.");

        return $cookie;
    }

    private function expiredForm(): void
    {
        Route::middleware('web')->post('panel/_expired', fn () => throw new TokenMismatchException);
    }

    public function test_the_panel_has_its_own_longer_session(): void
    {
        $name = config('session.cookie');

        $panel = $this->cookie($this->get(route('panel.login')), $name.'-panel');

        $this->assertEqualsWithDelta(now()->addMinutes(720)->getTimestamp(), $panel->getExpiresTime(), 5);
        $this->assertSame($name, config('session.cookie'));
        $this->assertSame(120, config('session.lifetime'));
    }

    public function test_the_website_keeps_the_normal_session(): void
    {
        Route::middleware('web')->get('_test/page', fn () => 'ok');

        $cookie = $this->cookie($this->get('_test/page'), config('session.cookie'));

        $this->assertEqualsWithDelta(now()->addMinutes(120)->getTimestamp(), $cookie->getExpiresTime(), 5);
    }

    public function test_changing_your_own_password_keeps_you_logged_in(): void
    {
        $user = $this->panelUser();
        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password']);
        $this->get(route('panel.home'))->assertOk();

        $this->put(route('panel.users.password', $user), [
            'password' => 'een-nieuw-wachtwoord',
            'password_confirmation' => 'een-nieuw-wachtwoord',
            'current_password' => 'password',
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        $this->get(route('panel.home'))->assertOk();
    }

    public function test_an_expired_form_of_a_guest_goes_to_the_login_page_with_a_message(): void
    {
        $this->expiredForm();

        $this->post('panel/_expired')
            ->assertRedirect(route('panel.login'))
            ->assertSessionHas('expired', self::NOT_SAVED);
        $this->get(route('panel.login'))->assertSee(self::NOT_SAVED);
    }

    public function test_an_expired_form_of_a_logged_in_user_goes_back(): void
    {
        $this->expiredForm();
        $this->actingAs($this->panelUser());

        $this->from(route('panel.home'))->post('panel/_expired')
            ->assertRedirect(route('panel.home'))
            ->assertSessionHas('error');
    }

    public function test_sending_a_form_while_logged_out_says_nothing_was_saved(): void
    {
        $this->post(route('panel.events.store'), [])
            ->assertRedirect(route('panel.login'))
            ->assertSessionHas('expired', self::NOT_SAVED);
    }

    public function test_opening_a_page_while_logged_out_says_nothing(): void
    {
        $this->get(route('panel.home'))->assertRedirect(route('panel.login'))->assertSessionMissing('expired');
    }
}
