<?php

namespace Tests\Feature\Panel\System;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Panel\PanelTestCase;

class LoginTest extends PanelTestCase
{
    private const FAILED = 'De gebruikersnaam of het wachtwoord is onjuist, of er zijn te veel pogingen gedaan. Probeer het over een minuut opnieuw.';

    public function test_login_page_is_shown_to_guests(): void
    {
        $this->get(route('panel.login'))
            ->assertOk()
            ->assertSee('<form class="login__form" method="POST" action="'.route('panel.login').'"', false);
    }

    public function test_logged_in_user_on_login_page_goes_home(): void
    {
        $this->actingAs($this->panelUser())->get(route('panel.login'))->assertRedirect(route('panel.home'));
    }

    public function test_valid_credentials_log_in_and_redirect_home(): void
    {
        $user = $this->panelUser();

        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password'])
            ->assertRedirect(route('panel.home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_goes_back_to_the_page_they_asked_for(): void
    {
        $this->panelUser();

        $this->get(route('panel.signups.index'))->assertRedirect(route('panel.login'));

        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password'])
            ->assertRedirect(route('panel.signups.index'));
    }

    public function test_wrong_password_gives_the_generic_message(): void
    {
        $this->panelUser();

        $this->from(route('panel.login'))
            ->post(route('panel.login'), ['username' => 'panel', 'password' => 'wrong'])
            ->assertRedirect(route('panel.login'))
            ->assertSessionHasErrors(['username' => self::FAILED]);

        $this->assertGuest();
    }

    public function test_unknown_username_gives_the_same_message(): void
    {
        $this->post(route('panel.login'), ['username' => 'niemand', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => self::FAILED]);

        $this->assertGuest();
    }

    public function test_missing_fields_are_rejected(): void
    {
        $this->post(route('panel.login'), [])->assertSessionHasErrors(['username', 'password']);

        $this->assertGuest();
    }

    public function test_too_many_attempts_are_throttled_per_username_and_ip(): void
    {
        $this->panelUser();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'wrong']);
        }

        // The correct password no longer works for this username from this IP.
        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => self::FAILED]);
        $this->assertGuest();

        // Another username from the same IP is not blocked.
        $this->panelUser('andere');
        $this->post(route('panel.login'), ['username' => 'andere', 'password' => 'password'])
            ->assertRedirect(route('panel.home'));
    }

    public function test_successful_login_clears_the_attempts(): void
    {
        $this->panelUser();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'wrong']);
        }

        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password'])
            ->assertRedirect(route('panel.home'));

        auth()->logout();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'wrong']);
        }

        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password'])
            ->assertRedirect(route('panel.home'));
    }

    public function test_login_regenerates_the_session(): void
    {
        $this->panelUser();

        $this->get(route('panel.login'));
        $before = session()->getId();

        $this->post(route('panel.login'), ['username' => 'panel', 'password' => 'password']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_hash_made_with_password_hash_still_logs_in(): void
    {
        DB::table('users')->insert([
            'name' => 'Oude gebruiker',
            'username' => 'oud',
            'password' => password_hash('oud-wachtwoord', PASSWORD_DEFAULT),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(route('panel.login'), ['username' => 'oud', 'password' => 'oud-wachtwoord'])
            ->assertRedirect(route('panel.home'));

        $this->assertAuthenticated();
        $this->assertTrue(password_verify('oud-wachtwoord', DB::table('users')->where('username', 'oud')->value('password')));
    }

    public function test_logout_logs_out_invalidates_the_session_and_regenerates_the_token(): void
    {
        $user = $this->panelUser();

        $this->actingAs($user)->withSession(['marker' => 'x']);
        $this->get(route('panel.home'));
        $token = session()->token();

        $this->post(route('panel.logout'))->assertRedirect(route('panel.login'));

        $this->assertGuest();
        $this->assertFalse(session()->has('marker'));
        $this->assertNotSame($token, session()->token());
    }

    public function test_logout_is_not_available_as_get(): void
    {
        $this->actingAs($this->panelUser())->get('/panel/logout')->assertStatus(405);
    }
}
