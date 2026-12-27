<?php

namespace App\Support\Content;

use App\Models\Event;
use App\Rules\SafeLink;
use App\Services\Settings\SiteSettings;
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
        '{discord}' => 'de link naar Discord',
        '{instagram}' => 'de link naar Instagram',
        '{facebook}' => 'de link naar Facebook',
        '{email}' => 'het e-mailadres van de organisatie',
    ];

    /** The words that may stand where an address is asked: the link of a button, or a link in a text. */
    public const LINKS = ['{discord}', '{instagram}', '{facebook}', '{email}', 'mailto:{email}'];

    /** @return array<string, string> */
    public static function values(?Event $event): array
    {
        $settings = app(SiteSettings::class);

        return [
            '{editie}' => $event?->name ?? $settings->organisationName(),
            '{datum}' => $event?->formatted_date ?? 'Datum volgt',
            '{tijd}' => $event?->formatted_time ?? '17:00',
            '{eindtijd}' => $event?->formatted_end_time ?? Event::DEFAULT_END_TIME,
            '{locatie}' => $event?->location_label ?? $settings->locationName(),
            '{adres}' => $event?->address_label ?? $settings->locationAddress(),
            '{frietkar}' => self::price($event),
            '{discord}' => $settings->link('discord') ?? '',
            '{instagram}' => $settings->link('instagram') ?? '',
            '{facebook}' => $settings->link('facebook') ?? '',
            '{email}' => $settings->publicEmail() ?? '',
        ];
    }

    /**
     * The address a link goes to. A placeholder gives the address from the settings, mailto for the
     * e-mail address, or null when that setting is empty. Anything else is returned as it is.
     */
    public static function link(?string $url): ?string
    {
        $url = trim((string) $url);

        if (! in_array($url, self::LINKS, true)) {
            return $url === '' ? null : $url;
        }

        $settings = app(SiteSettings::class);

        if (str_contains($url, '{email}')) {
            $email = $settings->publicEmail();

            return $email !== null && SafeLink::allows('mailto:'.$email) ? 'mailto:'.$email : null;
        }

        return $settings->link(trim($url, '{}'));
    }

    /**
     * Markdown turns a link to a placeholder into href="%7Bdiscord%7D". This fills those in. A link
     * whose setting is empty becomes plain text, and a paragraph that was only that link goes.
     */
    public static function fillLinks(string $html): string
    {
        $link = '<a\b([^>]*?)href="((?:mailto:)?)%7B(discord|instagram|facebook|email)%7D"([^>]*)>((?:(?!</a>).)*)</a>';
        $target = fn (array $match): ?string => self::link($match[2].'{'.$match[3].'}');

        $html = preg_replace_callback(
            '~<p>\s*'.$link.'\s*</p>\s*~s',
            fn (array $match) => $target($match) === null ? '' : $match[0],
            $html,
        );

        return preg_replace_callback('~'.$link.'~s', function (array $match) use ($target): string {
            $url = $target($match);

            // An unknown combination such as mailto:{discord} has no address either.
            return $url === null || str_contains($url, '{')
                ? $match[5]
                : '<a'.$match[1].'href="'.e($url).'"'.$match[4].'>'.$match[5].'</a>';
        }, $html);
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

        return new HtmlString(trim(strtr(self::fillLinks(self::markdown($text)), array_map('e', self::values($event)))));
    }

    /**
     * The Markdown of the panel as HTML: typed HTML is dropped and so are unsafe links. A page has
     * one main heading, so a "#" heading is shown as "##".
     */
    public static function markdown(string $text): string
    {
        $html = Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return str_replace(['<h1>', '</h1>'], ['<h2>', '</h2>'], $html);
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
