<?php

namespace App\Mail;

use App\Mail\Concerns\UsesSiteSettings;
use App\Models\Signup;
use App\Services\Settings\SiteSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SignupConfirmation extends Mailable
{
    use Queueable, SerializesModels, UsesSiteSettings;

    public function __construct(public Signup $signup) {}

    public function envelope(): Envelope
    {
        return $this->siteEnvelope(app(SiteSettings::class)->organisationName().' - Inschrijving');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.signup-confirmation',
            text: 'mail.signup-confirmation-text',
            with: [
                'name' => $this->signup->full_name,
                'eventName' => $this->signup->event->name,
                'day' => $this->signup->event->starts_at->format('j'),
                'month' => $this->signup->event->starts_at->locale('nl')->translatedFormat('F'),
                'date' => $this->signup->event->formatted_date,
                'time' => $this->signup->event->formatted_time,
                'endTime' => $this->signup->event->formatted_end_time,
                'location' => $this->signup->event->location_label,
                'address' => $this->signup->event->address_label,
                'classroom' => $this->signup->classroom?->number,
                'snackCarPrice' => $this->signup->wants_snack_car
                    ? number_format((float) $this->signup->event->snack_car_price, 2, ',', '.')
                    : null,
            ],
        );
    }
}
