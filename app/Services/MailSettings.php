<?php

namespace App\Services;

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
        $mailer = (string) config('mail.default');
        $host = config("mail.mailers.{$mailer}.host");
        $port = config("mail.mailers.{$mailer}.port");
        $replyTo = config('mail.reply_to.address');

        return array_filter([
            'Mailer' => $mailer,
            'Server' => $host ? $host.($port ? ':'.$port : '') : null,
            'Afzender' => trim(config('mail.from.name').' <'.config('mail.from.address').'>'),
            'Antwoordadres' => $replyTo,
            'Berichten van de contactpagina naar' => config('mail.contact.address') ?: 'niet ingesteld, berichten staan alleen in het panel',
            'Mailings per minuut' => (string) config('mail.mailings.per_minute', 30),
        ]);
    }
}
