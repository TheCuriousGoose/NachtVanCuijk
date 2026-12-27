<?php

namespace Tests\Feature\Panel\System;

use Illuminate\Auth\Events\Attempting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Panel\PanelTestCase;

class LoginLimitTest extends PanelTestCase
{
    private function login(string $username, string $password, string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('panel.login'), ['username' => $username, 'password' => $password]);
    }

    public function test_one_address_is_limited_whatever_the_username(): void
    {
        $this->panelUser();

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->login('gok'.$attempt, 'wrong', '10.0.0.1');
        }

        $this->login('panel', 'password', '10.0.0.1')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_one_username_is_limited_across_addresses(): void
    {
        $this->panelUser();

        for ($address = 1; $address <= 6; $address++) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->login('panel', 'wrong', '10.0.0.'.$address);
            }
        }

        $this->login('panel', 'password', '10.0.0.99')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_one_address_cannot_lock_a_colleague_out(): void
    {
        $this->panelUser();

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->login('panel', 'wrong', '10.0.0.1');
        }

        $this->login('panel', 'password', '10.0.0.2')->assertRedirect(route('panel.home'));
    }

    public function test_good_logins_do_not_use_up_the_limits(): void
    {
        $this->panelUser();

        for ($attempt = 0; $attempt < 35; $attempt++) {
            $this->login('panel', 'password', '10.0.0.1')->assertRedirect(route('panel.home'));
            auth()->logout();
        }
    }

    public function test_a_try_is_counted_before_the_password_is_checked(): void
    {
        $this->panelUser();
        $counted = [];
        Event::listen(Attempting::class, function () use (&$counted): void {
            $counted = [RateLimiter::attempts('login:panel|10.0.0.1'), RateLimiter::attempts('login-ip:10.0.0.1'), RateLimiter::attempts('login-username:panel')];
        });

        $this->login('panel', 'wrong', '10.0.0.1');

        $this->assertSame([1, 1, 1], $counted);
    }
}
