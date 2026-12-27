<?php

namespace App\Http\Requests\Panel\System;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const PER_PAIR = 5;

    /** A whole school can share one address. */
    private const PER_IP = 20;

    /** High, and refused tries do not count here: one address cannot lock a colleague out. */
    private const PER_USERNAME = 30;

    private const SECONDS = 60;

    /** One message, so it does not reveal that the limit applied. */
    private const FAILED_MESSAGE = 'De gebruikersnaam of het wachtwoord is onjuist, of er zijn te veel pogingen gedaan. Probeer het over een minuut opnieuw.';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /** @throws ValidationException */
    public function authenticate(): void
    {
        // Counted before the check, so parallel tries cannot all slip through.
        $this->count();

        if (! Auth::attempt($this->only('username', 'password'))) {
            throw $this->failure();
        }

        RateLimiter::clear($this->pairKey());
        RateLimiter::decrement($this->ipKey(), self::SECONDS);
        RateLimiter::decrement($this->usernameKey(), self::SECONDS);
    }

    /** @throws ValidationException when one of the limits is reached */
    private function count(): void
    {
        $limits = [
            $this->pairKey() => self::PER_PAIR,
            $this->ipKey() => self::PER_IP,
            $this->usernameKey() => self::PER_USERNAME,
        ];

        try {
            // The file cache does not count atomically by itself.
            Cache::lock('login-attempts', 5)->block(3, function () use ($limits): void {
                foreach ($limits as $key => $limit) {
                    if (RateLimiter::hit($key, self::SECONDS) > $limit) {
                        throw $this->failure();
                    }
                }
            });
        } catch (LockTimeoutException) {
            throw $this->failure();
        }
    }

    private function pairKey(): string
    {
        return 'login:'.$this->username().'|'.$this->ip();
    }

    private function ipKey(): string
    {
        return 'login-ip:'.$this->ip();
    }

    private function usernameKey(): string
    {
        return 'login-username:'.$this->username();
    }

    private function username(): string
    {
        return Str::transliterate(Str::lower($this->string('username')));
    }

    private function failure(): ValidationException
    {
        return ValidationException::withMessages(['username' => self::FAILED_MESSAGE]);
    }
}
