<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Verifies a reCAPTCHA response with Google. Fails closed, except without a secret in local and testing. */
class Recaptcha implements ValidationRule
{
    private const URL = 'https://www.google.com/recaptcha/api/siteverify';

    private const UNAVAILABLE = 'De reCAPTCHA kon niet gecontroleerd worden. Probeer het later opnieuw.';

    /** Also run when the field is missing from the request. */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = config('services.recaptcha.secret_key');

        if (blank($secret)) {
            if (! app()->environment(['local', 'testing'])) {
                Log::error('reCAPTCHA secret key is not configured.');
                $fail(self::UNAVAILABLE);
            }

            return;
        }

        if (! is_string($value) || $value === '') {
            $fail('Vul de reCAPTCHA in');

            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::URL, [
                'secret' => $secret,
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);
        } catch (ConnectionException) {
            Log::warning('reCAPTCHA could not be reached.');
            $fail(self::UNAVAILABLE);

            return;
        }

        if (! $response->successful()) {
            Log::warning('reCAPTCHA returned an error.', ['status' => $response->status()]);
            $fail(self::UNAVAILABLE);

            return;
        }

        if ($response->json('success') !== true) {
            $fail('Vul de reCAPTCHA in');
        }
    }
}
