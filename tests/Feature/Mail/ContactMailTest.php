<?php

namespace Tests\Feature\Mail;

use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'mail.default' => 'array',
            'mail.contact.address' => 'organisatie@example.com',
            'mail.reply_to' => ['address' => 'algemeen@example.com', 'name' => null],
            'services.recaptcha.secret_key' => null,
        ]);
        Mail::purge();
    }

    public function test_the_notification_answers_to_the_sender_and_shows_the_text_safely(): void
    {
        $this->post('/contact', [
            'name' => "Jan van 't Hof",
            'email' => 'jan@example.com',
            'message' => "Regel 1\n<b>Regel 2</b>",
        ])->assertSessionHas('contact_status');

        $sent = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $message = ContactMessage::query()->sole();

        $this->assertSame('organisatie@example.com', $sent->getTo()[0]->getAddress());
        $this->assertSame(['jan@example.com'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));
        $this->assertSame('Nacht van Cuijk - Nieuw bericht via de website', $sent->getSubject());
        $this->assertStringContainsString('Jan van &#039;t Hof', $sent->getHtmlBody());
        $this->assertStringContainsString('&lt;b&gt;Regel 2&lt;/b&gt;', $sent->getHtmlBody());
        $this->assertStringNotContainsString('<b>Regel 2</b>', $sent->getHtmlBody());
        $this->assertStringContainsString("Van: Jan van 't Hof (jan@example.com)", $sent->getTextBody());
        $this->assertStringContainsString(route('panel.messages.show', $message->id), $sent->getTextBody());
    }
}
