<?php

namespace Tests\Feature\Mail;

use App\Models\Event;
use App\Models\Mailing;
use App\Models\Signup;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

/** A current and a previous edition with signups, and a look at what was actually sent. */
trait CreatesAudiences
{
    protected Event $previous;

    protected Event $current;

    protected function createEditions(): void
    {
        $this->previous = Event::factory()->create(['starts_at' => '2026-06-05 17:00:00']);
        $this->current = Event::factory()->active()->create(['name' => 'Nacht van Cuijk XX', 'starts_at' => '2027-03-05 17:00:00']);
    }

    /** @param array<string, mixed> $attributes */
    protected function signup(Event $event, string $email, array $attributes = []): Signup
    {
        return Signup::factory()->for($event)->create($attributes + ['email' => $email, 'classroom_id' => null]);
    }

    /** A draft for the previous edition with one signup per address. */
    protected function draftFor(string ...$emails): Mailing
    {
        foreach ($emails as $email) {
            $this->signup($this->previous, $email);
        }

        return Mailing::factory()->create();
    }

    /** @return list<Email> */
    protected function sentMails(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()
            ->map(fn ($message) => $message->getOriginalMessage())
            ->values()
            ->all();
    }

    /** @return list<string> the recipients of everything that was sent, in order */
    protected function sentTo(): array
    {
        return array_map(fn (Email $mail) => $mail->getTo()[0]->getAddress(), $this->sentMails());
    }
}
