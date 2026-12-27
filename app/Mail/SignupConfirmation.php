<?php

namespace App\Mail;

use App\Mail\Concerns\UsesSiteSettings;
use App\Models\Signup;
use App\Services\Settings\SiteSettings;
use App\Support\Events\EventDirectionsUrlBuilder;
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
        $event = $this->signup->event;
        $price = (float) $event->snack_car_price;

        return new Content(
            view: 'mail.signup-confirmation',
            text: 'mail.signup-confirmation-text',
            with: [
                'name' => $this->signup->full_name,
                'eventName' => $event->name,
                'day' => $event->starts_at->format('j'),
                'month' => $event->starts_at->locale('nl')->translatedFormat('F'),
                'date' => $event->formatted_date,
                'time' => $event->formatted_time,
                'endTime' => $event->formatted_end_time,
                'location' => $event->location_label,
                'address' => $event->address_label,
                'classroom' => $this->signup->classroom?->number,
                'snackCar' => $this->snackCarLine((bool) $this->signup->wants_snack_car, $price),
                'routeUrl' => EventDirectionsUrlBuilder::build($event),
                // Both exist for the active event only.
                'calendarUrl' => $event->is_active ? route('calendar', $event) : null,
                'competitionsUrl' => $event->is_active && $event->competitionGames()->exists() ? route('competitions.create') : null,
            ],
        );
    }

    private function snackCarLine(bool $wanted, float $price): string
    {
        if (! $wanted) {
            return 'Je hebt niet voor de frietkar gekozen.';
        }

        return $price > 0
            ? 'Je hebt gekozen voor de frietkar (€ '.number_format($price, 2, ',', '.').'). Neem dit contant mee als je gaat inchecken!'
            : 'Je hebt gekozen voor de frietkar.';
    }
}
