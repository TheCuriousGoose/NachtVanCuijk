<?php

namespace App\Services\Settings;

use App\Models\Event;
use App\Models\Setting;
use App\Rules\SafeLink;
use Illuminate\Support\Facades\DB;

/**
 * What an organiser sets under Instellingen > Algemeen. A setting that was never changed has the
 * built-in value, or the one from .env. The saved values are read once per request or queued job
 * (the container binding is scoped).
 */
class SiteSettings
{
    /** The networks with a link, in the order the footer always had them. */
    public const array NETWORKS = ['instagram' => 'Instagram', 'discord' => 'Discord', 'facebook' => 'Facebook'];

    /** @var array<string, string>|null The saved values, null until they are read. */
    private ?array $saved = null;

    /** @return array<string, string> what each setting is without saving anything */
    public function defaults(): array
    {
        return [
            'organisation_name' => 'Nacht van Cuijk',
            'location_name' => Event::DEFAULT_LOCATION_NAME,
            'location_address' => Event::DEFAULT_LOCATION_ADDRESS,
            'contact_addresses' => implode("\n", self::addresses(config('mail.contact.address'))),
            'public_email' => 'info@denachtvancuijk.nl',
            'sender_name' => (string) config('mail.from.name'),
            'reply_to_address' => (string) config('mail.reply_to.address'),
            'discord_url' => 'https://discord.gg/3zhYPS3gZM',
            'instagram_url' => 'https://www.instagram.com/nachtvancuijk/',
            'facebook_url' => 'https://www.facebook.com/NachtvanCuijk/',
            // Changed under Menu en footer.
            'header_button_enabled' => '1',
            'header_button_label' => 'Inschrijven',
            'header_button_link' => 'page:signup',
            'footer_copyright' => 'Copyright © Nacht Van Cuijk',
        ];
    }

    public function get(string $key): string
    {
        return $this->saved()[$key] ?? $this->defaults()[$key];
    }

    /** The value somebody chose, or null while the built-in one counts. */
    public function chosen(string $key): ?string
    {
        return $this->saved()[$key] ?? null;
    }

    /**
     * Keeps only what differs from the built-in value, so a setting nobody changed keeps following
     * the application and .env.
     *
     * @param  array<string, string|null>  $values
     */
    public function save(array $values): void
    {
        $defaults = $this->defaults();

        DB::transaction(function () use ($values, $defaults): void {
            foreach (array_intersect_key($values, $defaults) as $key => $value) {
                if ((string) $value === $defaults[$key]) {
                    Setting::query()->whereKey($key)->delete();
                } else {
                    Setting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
                }
            }
        });

        $this->forget();
    }

    /** The one place to clear after a change; a cache across requests belongs here too. */
    public function forget(): void
    {
        $this->saved = null;
    }

    public function organisationName(): string
    {
        return $this->get('organisation_name') ?: $this->defaults()['organisation_name'];
    }

    public function locationName(): string
    {
        return $this->get('location_name') ?: Event::DEFAULT_LOCATION_NAME;
    }

    public function locationAddress(): string
    {
        return $this->get('location_address') ?: Event::DEFAULT_LOCATION_ADDRESS;
    }

    /** @return list<string> who is told about a message of the contact page; empty for nobody */
    public function contactAddresses(): array
    {
        return self::addresses($this->get('contact_addresses'));
    }

    /** @return list<string> the addresses in a text with one per line, or separated by commas */
    public static function addresses(?string $text): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY)));
    }

    /** The address the mails show, or null for none. */
    public function publicEmail(): ?string
    {
        return $this->get('public_email') ?: null;
    }

    public function senderName(): string
    {
        return $this->get('sender_name') ?: (string) config('mail.from.name');
    }

    public function replyToAddress(): ?string
    {
        return $this->get('reply_to_address') ?: null;
    }

    /** A chosen reply address goes by the sender name; the one from .env keeps its own. */
    public function replyToName(): ?string
    {
        return $this->chosen('reply_to_address') === null ? config('mail.reply_to.name') : $this->senderName();
    }

    /** The link of a network, or null when it is empty: then it shows nowhere. */
    public function link(string $network): ?string
    {
        $url = $this->get($network.'_url');

        return str_starts_with($url, 'https://') && SafeLink::allows($url) ? $url : null;
    }

    /** @return array<string, string> name of the network => link, only the filled in ones */
    public function socialLinks(): array
    {
        $links = [];

        foreach (self::NETWORKS as $network => $name) {
            if (($url = $this->link($network)) !== null) {
                $links[$name] = $url;
            }
        }

        return $links;
    }

    /** @return array<string, string> */
    private function saved(): array
    {
        // A page must not fail because this table cannot be read; the built-in values count then.
        return $this->saved ??= rescue(
            fn () => Setting::query()->pluck('value', 'key')->map(fn ($value) => (string) $value)->all(),
            [],
        );
    }
}
