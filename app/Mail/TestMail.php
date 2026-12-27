<?php

namespace App\Mail;

use App\Mail\Concerns\UsesSiteSettings;
use App\Services\Settings\SiteSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent from the settings page to check the mail settings. */
class TestMail extends Mailable
{
    use Queueable, SerializesModels, UsesSiteSettings;

    public function envelope(): Envelope
    {
        return $this->siteEnvelope(app(SiteSettings::class)->organisationName().' - Testmail');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.test',
            text: 'mail.test-text',
            with: ['sentAt' => now()->format('d-m-Y H:i')],
        );
    }
}
