<?php

namespace App\Services\Mail;

use App\Services\Settings\SiteSettings;

/** What the panel may know and say about the mail settings. Never the password. */
class MailSettings
{
    /** The log and array mailers accept every mail and deliver none. */
    public static function delivers(): bool
    {
        return ! in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array'], true);
    }

    /** @return array<string, string> */
    public static function summary(): array
    {
        $settings = app(SiteSettings::class);
        $mailer = (string) config('mail.default');
        $host = config("mail.mailers.{$mailer}.host");
        $port = config("mail.mailers.{$mailer}.port");

        return array_filter([
            'Mailer' => $mailer,
            'Server' => $host ? $host.($port ? ':'.$port : '') : null,
            'Afzender' => trim($settings->senderName().' <'.config('mail.from.address').'>'),
            'Antwoordadres' => $settings->replyToAddress(),
            'Berichten van de contactpagina naar' => implode(', ', $settings->contactAddresses()) ?: 'niet ingesteld, berichten staan alleen in het panel',
            'Mailings per minuut' => (string) config('mail.mailings.per_minute', 30),
        ]);
    }

    /**
     * The passwords and keys that live in .env: only whether they are filled in, never a value.
     *
     * @return array<string, bool>
     */
    public static function secrets(): array
    {
        $mailer = (string) config('mail.default');
        $database = (string) config('database.default');

        return [
            'Wachtwoord van de mailserver' => filled(config("mail.mailers.{$mailer}.password")),
            'reCAPTCHA sitesleutel' => filled(config('services.recaptcha.site_key')),
            'reCAPTCHA geheime sleutel' => filled(config('services.recaptcha.secret_key')),
            'Wachtwoord van de database' => filled(config("database.connections.{$database}.password")),
        ];
    }
}
