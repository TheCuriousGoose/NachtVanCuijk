<?php

namespace App\Rules;

use App\Support\Content\EditionText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A link an organiser may put on a page: a page of this site, https or mailto. */
class SafeLink implements ValidationRule
{
    public static function message(): string
    {
        return 'Vul een adres in dat begint met / (een pagina van deze site, bijvoorbeeld '.route('signup.create', absolute: false).'), https:// of mailto:.';
    }

    public static function allows(string $url): bool
    {
        // Stands for an address from the settings, which is checked when it is filled in.
        if (in_array($url, EditionText::LINKS, true)) {
            return true;
        }

        // Spaces and control characters can hide another scheme; "//" and "/\" leave the site.
        if (preg_match('/[\s\x00-\x1f\x7f\\\\]/u', $url) !== 0) {
            return false;
        }

        if (preg_match('~^/(?!/)~', $url) === 1) {
            return true;
        }

        if (preg_match('~^mailto:[^@]+@[^@]+$~i', $url) === 1) {
            return true;
        }

        return preg_match('~^https://[^/?#@]+([/?#]|$)~i', $url) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail(self::message());
        }
    }
}
