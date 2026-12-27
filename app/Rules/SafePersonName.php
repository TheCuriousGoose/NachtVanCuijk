<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Names are repeated in mails, where a web address would become a clickable link. */
class SafePersonName implements ValidationRule
{
    private const CONTROL = '/[\p{Cc}\x{2028}\x{2029}]/u';

    // ".de" counts only with a path behind it: "Dr.de Jong" is a name.
    private const WEB_ADDRESS = '~://|www\.|[\p{L}\p{N}-]{2,}\.(?:nl|com|net|org|be|eu|info|biz|xyz|online|site|shop|app|dev|io|gg|me|co|ru|cn|tk|ly)(?![\p{L}\p{N}])|[\p{L}\p{N}-]+\.[a-z]{2,}/~iu';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (preg_match(self::CONTROL, $value) !== 0) {
            $fail('Gebruik alleen gewone tekens, op één regel.');
        } elseif (preg_match(self::WEB_ADDRESS, $value) === 1) {
            $fail('Vul alleen je naam in, zonder webadres.');
        }
    }
}
