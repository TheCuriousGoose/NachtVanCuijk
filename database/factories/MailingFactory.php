<?php

namespace Database\Factories;

use App\Enums\MailingAudience;
use App\Models\Event;
use App\Models\Mailing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Mailing> */
class MailingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'subject' => 'Nieuws over {editie}',
            'body' => "Hoi {voornaam},\n\nKom je op {datum} om {tijd}?",
            'audience' => MailingAudience::Previous,
        ];
    }

    public function forEdition(Event $event): static
    {
        return $this->state(['audience' => MailingAudience::Edition, 'event_id' => $event->id]);
    }
}
