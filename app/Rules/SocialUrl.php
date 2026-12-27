<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An https address on one of the hosts of a network, so a link cannot land in the wrong field. */
class SocialUrl implements ValidationRule
{
    /** @param  list<string>  $hosts */
    public function __construct(private array $hosts) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $url = is_string($value) ? $value : '';
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $known = array_filter($this->hosts, fn (string $allowed) => $host === $allowed || str_ends_with($host, '.'.$allowed));

        if (! str_starts_with($url, 'https://') || ! SafeLink::allows($url) || $known === []) {
            $fail('Vul een link in die begint met https:// en naar '.implode(' of ', $this->hosts).' gaat.');
        }
    }
}
