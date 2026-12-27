<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Fills in the words between braces in texts written in the panel, for pages and mailings.
 * Unknown words between braces stay as they are. Without an edition nothing becomes empty.
 */
final class EditionText
{
    /** The placeholders with what they stand for, to show next to a text field. */
    public const PLACEHOLDERS = [
        '{editie}' => 'de naam van de editie',
        '{datum}' => 'de datum',
        '{tijd}' => 'de begintijd',
        '{eindtijd}' => 'de eindtijd',
        '{locatie}' => 'de locatie',
        '{adres}' => 'het adres',
        '{frietkar}' => 'de prijs van de frietkar',
    ];

    /** @return array<string, string> */
    public static function values(?Event $event): array
    {
        return [
            '{editie}' => $event?->name ?? 'Nacht van Cuijk',
            '{datum}' => $event?->formatted_date ?? 'Datum volgt',
            '{tijd}' => $event?->formatted_time ?? '17:00',
            '{eindtijd}' => $event?->formatted_end_time ?? Event::DEFAULT_END_TIME,
            '{locatie}' => $event?->location_label ?? Event::DEFAULT_LOCATION_NAME,
            '{adres}' => $event?->address_label ?? Event::DEFAULT_LOCATION_ADDRESS,
            '{frietkar}' => self::price($event),
        ];
    }

    /** For titles, labels and other one line texts. Escape the result as usual. */
    public static function plain(?string $text, ?Event $event): string
    {
        return strtr((string) $text, self::values($event));
    }

    /** Markdown without raw HTML and unsafe links. The values are put in afterwards, escaped. */
    public static function html(?string $text, ?Event $event): HtmlString
    {
        if (blank($text)) {
            return new HtmlString('');
        }

        $html = Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return new HtmlString(trim(strtr($html, array_map('e', self::values($event)))));
    }

    private static function price(?Event $event): string
    {
        if ($event === null) {
            return 'prijs volgt';
        }

        $price = (float) $event->snack_car_price;

        return $price > 0 ? "€\u{00A0}".number_format($price, 2, ',', '.') : 'gratis';
    }
}
