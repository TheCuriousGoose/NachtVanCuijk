<?php

namespace App\Mail;

use App\Mail\Concerns\UsesSiteSettings;
use App\Models\ContactMessage;
use App\Services\Settings\SiteSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Address;

/** Tells the organisation about a message of the contact page. Answering goes to the sender. */
class ContactMessageReceived extends Mailable
{
    use Queueable, SerializesModels, UsesSiteSettings;

    public function __construct(public ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        // Nothing the visitor typed in the subject. Answering goes to the sender.
        return $this->siteEnvelope(
            app(SiteSettings::class)->organisationName().' - Nieuw bericht via de website',
            new Address($this->contactMessage->email, $this->contactMessage->name),
        );
    }

    public function content(): Content
    {
        // Not "message": mail views already have a variable of that name.
        return new Content(
            view: 'mail.contact-message',
            text: 'mail.contact-message-text',
            with: [
                'name' => $this->contactMessage->name,
                'email' => $this->contactMessage->email,
                'body' => $this->contactMessage->message,
                'url' => route('panel.messages.show', $this->contactMessage->getKey()),
            ],
        );
    }
}
