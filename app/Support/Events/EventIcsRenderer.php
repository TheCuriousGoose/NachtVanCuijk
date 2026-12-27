<?php

namespace App\Support\Events;

use App\Models\Event;
use Carbon\CarbonInterface;

/** RFC 5545. */
final class EventIcsRenderer
{
    public static function render(Event $event): string
    {
        // UTC, so no VTIMEZONE block is needed.
        $moment = fn (CarbonInterface $time): string => $time->copy()->utc()->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Nacht van Cuijk//Website//NL',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:edition-'.$event->getKey().'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'),
            'DTSTAMP:'.$moment(now()),
            'DTSTART:'.$moment($event->starts_at),
            'DTEND:'.$moment($event->endMoment()),
            'SUMMARY:'.self::escape($event->name),
            'LOCATION:'.self::escape($event->location_label.', '.$event->address_label),
            'URL:'.route('home'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\r\n" => '\n', "\r" => '\n', "\n" => '\n']);
    }

    /** A line holds at most 75 bytes and no character may be cut in two. */
    private static function fold(string $line): string
    {
        $folded = '';
        $length = 0;

        foreach (mb_str_split($line) as $character) {
            if ($length + strlen($character) > 75) {
                $folded .= "\r\n ";
                $length = 1;
            }

            $folded .= $character;
            $length += strlen($character);
        }

        return $folded;
    }
}
