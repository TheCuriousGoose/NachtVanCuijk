<?php

namespace App\Mail\Concerns;

use App\Services\Settings\SiteSettings;
use Illuminate\Mail\Mailables\Address as Sender;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * The sender name and reply address from the settings, as they are when the mail is sent, so a
 * mail waiting in the queue uses the current ones. The sender address stays the one from .env:
 * mail servers refuse other addresses.
 */
trait UsesSiteSettings
{
    /** @param  Address|null  $replyTo  instead of the reply address of the settings */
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
