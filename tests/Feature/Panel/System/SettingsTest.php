<?php

namespace Tests\Feature\Panel\System;

use App\Models\Setting;
use App\Services\Settings\SiteSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

/** Instellingen > Algemeen: what is shown, what is saved and what is refused. */
class SettingsTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.contact.address' => 'env@example.com',
            'mail.from' => ['address' => 'info@example.org', 'name' => 'Nacht Van Cuijk'],
            'mail.reply_to' => ['address' => null, 'name' => null],
        ]);
    }

    /** @return array<string, string> the form as it is shown before anything changed, plus changes */
    private function form(array $changes = []): array
    {
        return $changes + app(SiteSettings::class)->defaults();
    }

    private function save(array $changes)
    {
        return $this->from(route('panel.settings.general'))->put(route('panel.settings.general.update'), $this->form($changes));
    }

    public function test_guests_cannot_see_or_change_the_settings(): void
    {
        $this->get(route('panel.settings.general'))->assertRedirect(route('panel.login'));
        $this->put(route('panel.settings.general.update'), $this->form(['organisation_name' => 'Ander']))->assertRedirect(route('panel.login'));

        $this->assertSame(0, Setting::count());
    }

    public function test_the_form_starts_with_the_values_of_now(): void
    {
        $this->actingAs($this->panelUser());

        $this->get(route('panel.settings.general'))
            ->assertOk()
            ->assertSee('value="Nacht van Cuijk"', false)
            ->assertSee('value="Koning Willem 1 College"', false)
            ->assertSee('value="Jan van Cuijkstraat 52, 5431 GC Cuijk"', false)
            ->assertSee('value="info@denachtvancuijk.nl"', false)
            ->assertSee('value="https://discord.gg/3zhYPS3gZM"', false)
            ->assertSee('value="Nacht Van Cuijk"', false)
            ->assertSee('>env@example.com</textarea>', false)
            ->assertSee('info@example.org')
            ->assertSee('Gebruikers en e-mail');
    }

    public function test_passwords_and_keys_are_only_reported_as_set_or_not(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.password' => 'smtp-zeer-geheim',
            'services.recaptcha.site_key' => 'sleutel-van-de-site',
            'services.recaptcha.secret_key' => null,
        ]);
        $this->actingAs($this->panelUser());

        $this->get(route('panel.settings.general'))
            ->assertSeeInOrder(['Wachtwoord van de mailserver', 'Ingesteld', 'reCAPTCHA sitesleutel', 'Ingesteld', 'reCAPTCHA geheime sleutel', 'Niet ingesteld'])
            ->assertDontSee('smtp-zeer-geheim')
            ->assertDontSee('sleutel-van-de-site');
    }

    public function test_only_what_was_changed_is_stored(): void
    {
        $this->actingAs($this->panelUser());

        $this->save([])->assertRedirect(route('panel.settings.general'))->assertSessionHas('success', 'Instellingen opgeslagen.');
        $this->assertSame(0, Setting::count());

        // The address of .env keeps counting until somebody types another one.
        config(['mail.contact.address' => 'nieuw-in-env@example.com']);
        $this->assertSame(['nieuw-in-env@example.com'], app(SiteSettings::class)->contactAddresses());

        $this->save(['organisation_name' => 'LAN Cuijk', 'facebook_url' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['facebook_url' => '', 'organisation_name' => 'LAN Cuijk'], Setting::query()->orderBy('key')->pluck('value', 'key')->map(fn ($value) => (string) $value)->all());

        // Back to the built-in value: the row goes.
        $this->save(['organisation_name' => 'Nacht van Cuijk', 'facebook_url' => 'https://www.facebook.com/NachtvanCuijk/']);
        $this->assertSame(0, Setting::count());
    }

    public function test_several_addresses_are_kept_one_per_line(): void
    {
        $this->actingAs($this->panelUser());

        $this->save(['contact_addresses' => "een@example.com, twee@example.com\r\n\r\neen@example.com;drie@example.com"])->assertSessionHasNoErrors();

        $this->assertSame(['een@example.com', 'twee@example.com', 'drie@example.com'], app(SiteSettings::class)->contactAddresses());
        $this->assertSame("een@example.com\ntwee@example.com\ndrie@example.com", Setting::findOrFail('contact_addresses')->value);
        $this->get(route('panel.settings.index'))->assertSee('een@example.com, twee@example.com, drie@example.com');
    }

    public function test_empty_optional_fields_stay_empty(): void
    {
        $this->actingAs($this->panelUser());
        $optional = ['contact_addresses', 'public_email', 'reply_to_address', 'discord_url', 'instagram_url', 'facebook_url'];

        $this->save(array_fill_keys($optional, ''))->assertSessionHasNoErrors();

        $settings = app(SiteSettings::class);
        $this->assertSame([], $settings->contactAddresses());
        $this->assertNull($settings->publicEmail());
        $this->assertNull($settings->replyToAddress());
        $this->assertSame([], $settings->socialLinks());
        $this->get(route('panel.settings.general'))->assertOk()->assertDontSee('value="https://discord', false);
    }

    /** @return array<string, array{string, string}> */
    public static function refused(): array
    {
        return [
            'no name' => ['organisation_name', ''],
            'a second header in the name' => ['organisation_name', "Nacht\r\nBcc: x@evil.test"],
            'a second header in the sender' => ['sender_name', "Nacht\nBcc: x@evil.test"],
            'no sender' => ['sender_name', ''],
            'no location' => ['location_name', ''],
            'no address of the location' => ['location_address', ''],
            'a line break in the location' => ['location_name', "Zaal\nTwee"],
            'not an address' => ['public_email', 'info'],
            'a second header in the reply address' => ['reply_to_address', "a@example.com\r\nBcc: x@evil.test"],
            'one bad address among good ones' => ['contact_addresses', "goed@example.com\nniet-goed"],
            'a name with an address' => ['contact_addresses', 'Jan <jan@example.com>'],
            'more than ten addresses' => ['contact_addresses', implode("\n", array_map(fn ($i) => "a{$i}@example.com", range(1, 11)))],
            'a script link' => ['discord_url', 'javascript:alert(1)'],
            'no https' => ['instagram_url', 'http://www.instagram.com/x'],
            'another site' => ['facebook_url', 'https://evil.test/facebook.com'],
            'a lookalike host' => ['discord_url', 'https://notdiscord.gg/x'],
            'a user before the host' => ['instagram_url', 'https://instagram.com@evil.test/x'],
        ];
    }

    #[DataProvider('refused')]
    public function test_it_refuses(string $field, string $value): void
    {
        $this->actingAs($this->panelUser());

        $this->save([$field => $value])->assertRedirect(route('panel.settings.general'))->assertSessionHasErrors($field);

        $this->assertSame(0, Setting::count());
    }

    public function test_a_refused_form_keeps_what_was_typed_and_says_so_at_the_field(): void
    {
        $this->actingAs($this->panelUser());

        $this->followingRedirects()->save(['organisation_name' => 'Getypt', 'discord_url' => 'https://evil.test'])
            ->assertSee('Niet opgeslagen. Kijk bij de velden met een melding.')
            ->assertSee('value="Getypt"', false)
            ->assertSee('Vul een link in die begint met https:// en naar discord.gg of discord.com gaat.');
    }

    public function test_values_are_escaped(): void
    {
        $this->actingAs($this->panelUser());
        $this->save(['organisation_name' => '"><script>x()</script>'])->assertSessionHasNoErrors();

        $this->get(route('panel.settings.general'))->assertDontSee('<script>x()', false)->assertSee('&lt;script&gt;x()', false);
        $this->get('/panel/settings')->assertOk();
    }
}
