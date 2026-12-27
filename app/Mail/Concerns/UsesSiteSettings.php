<?php

namespace App\Mail\Concerns;

use App\Services\Settings\SiteSettings;
use Illuminate\Mail\Mailables\Address as Sender;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Read when sending, so queued mail is current. The from address stays: mail servers refuse others. */
trait UsesSiteSettings
{
    protected function siteEnvelope(string $subject, ?Address $replyTo = null): Envelope
    {
        $settings = app(SiteSettings::class);

        if ($replyTo === null && $settings->replyToAddress() !== null) {
            $replyTo = new Address($settings->replyToAddress(), (string) $settings->replyToName());
        }

        return new Envelope(
            from: new Sender((string) config('mail.from.address'), $settings->senderName()),
            subject: $subject,
            // Replaces the general reply address of .env; without one the header goes.
            using: [function (Email $email) use ($replyTo): void {
                $replyTo === null ? $email->getHeaders()->remove('Reply-To') : $email->replyTo($replyTo);
            }],
        );
    }
}
