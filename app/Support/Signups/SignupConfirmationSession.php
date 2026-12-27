<?php

namespace App\Support\Signups;

use App\Models\Event;
use App\Models\Signup;
use Illuminate\Contracts\Session\Session;

final class SignupConfirmationSession
{
    public const KEY = 'signup_ticket';

    public const MINUTES = 30;

    private const REPEAT_MINUTES = 2;

    public static function keep(Session $session, Signup $signup, bool $mailed, string $fingerprint): void
    {
        $session->put(self::KEY, [
            'event' => (int) $signup->event_id,
            'signup' => (int) $signup->getKey(),
            'name' => $signup->full_name,
            'classroom' => $signup->classroom()->value('number'),
            'email' => $signup->email,
            'snack_car' => (bool) $signup->wants_snack_car,
            'mailed' => $mailed,
            'input' => $fingerprint,
            'at' => now()->getTimestamp(),
        ]);
    }

    /** @return array<string, mixed>|null */
    public static function read(Session $session): ?array
    {
        $kept = $session->get(self::KEY);

        if (! is_array($kept) || self::age($kept) > self::MINUTES * 60) {
            $session->forget(self::KEY);

            return null;
        }

        return $kept;
    }

    public static function repeats(Session $session, Event $event, string $fingerprint): bool
    {
        $kept = self::read($session);

        return $kept !== null
            && ($kept['input'] ?? null) === $fingerprint
            && ($kept['event'] ?? null) === (int) $event->getKey()
            && self::age($kept) <= self::REPEAT_MINUTES * 60
            // The organisation may have removed it in the meantime.
            && Signup::query()->whereKey($kept['signup'] ?? 0)->exists();
    }

    /** @param  array<string, mixed>  $kept */
    private static function age(array $kept): int
    {
        return now()->getTimestamp() - (int) ($kept['at'] ?? 0);
    }
}
