<?php

namespace Tests\Feature\Mail;

use App\Mail\MailingMail;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UnsubscribeTest extends TestCase
{
    use CreatesAudiences;
    use RefreshDatabase;

    private MailingRecipient $recipient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createEditions();
        $this->recipient = MailingRecipient::factory()->create(['email' => 'jan@example.com']);
    }

    public function test_opening_the_link_only_asks_for_confirmation(): void
    {
        $url = MailingMail::unsubscribeUrl($this->recipient);

        $this->get($url)
            ->assertOk()
            ->assertSee('Wil je geen mailings meer krijgen')
            ->assertSee('method="post"', false)
            ->assertDontSee('jan@example.com');

        $this->assertSame(0, MailOptOut::count());
    }

    public function test_confirming_opts_out_and_withdraws_consent_on_every_signup(): void
    {
        $old = $this->signup($this->previous, 'Jan@Example.com', ['wants_updates' => true]);
        $new = $this->signup($this->current, 'jan@example.com', ['wants_updates' => true]);
        $other = $this->signup($this->current, 'kim@example.com', ['wants_updates' => true]);
        $url = MailingMail::unsubscribeUrl($this->recipient);

        $this->post($url)->assertOk()->assertSee('Je bent uitgeschreven');
        $this->post($url)->assertOk();

        $this->assertSame(['jan@example.com'], MailOptOut::pluck('email')->all());
        $this->assertTrue(MailOptOut::covers('JAN@example.com'));
        $this->assertFalse($old->fresh()->wants_updates);
        $this->assertFalse($new->fresh()->wants_updates);
        $this->assertTrue($other->fresh()->wants_updates);
        $this->get($url)->assertSee('Je bent uitgeschreven');
    }

    public function test_unsigned_and_altered_links_are_refused(): void
    {
        $other = MailingRecipient::factory()->create(['email' => 'kim@example.com']);
        $url = MailingMail::unsubscribeUrl($this->recipient);

        foreach ([
            url("/uitschrijven/{$this->recipient->id}"),
            str_replace("/uitschrijven/{$this->recipient->id}?", "/uitschrijven/{$other->id}?", $url),
            $url.'0',
            $url.'&extra=1',
        ] as $bad) {
            $this->get($bad)->assertForbidden();
            $this->post($bad)->assertForbidden();
        }

        $this->assertSame(0, MailOptOut::count());
    }

    public function test_the_link_stays_valid_behind_another_host_or_https(): void
    {
        $path = URL::signedRoute('mailings.unsubscribe', ['recipient' => $this->recipient->id], absolute: false);

        $this->get('https://www.nachtvancuijk.nl'.$path)->assertOk();
    }

    /** Mail programs POST without a session or token; the other forms stay protected. */
    public function test_one_click_unsubscribe_needs_no_csrf_token(): void
    {
        $url = MailingMail::unsubscribeUrl($this->recipient);
        // Laravel skips the CSRF check in unit tests; this turns it back on.
        $this->app['env'] = 'production';

        $this->post('/f1-hotlaps', ['name' => 'x', 'time' => '1:00.000'])->assertStatus(419);
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();

        $this->assertTrue(MailOptOut::covers('jan@example.com'));
    }

    public function test_confirmation_mails_are_still_sent_after_opting_out(): void
    {
        MailOptOut::add('jan@example.com');
        $signup = $this->signup($this->current, 'jan@example.com');

        $this->assertTrue($signup->sendConfirmation());

        $this->assertSame(['jan@example.com'], $this->sentTo());
        $this->assertNull($this->sentMails()[0]->getHeaders()->get('List-Unsubscribe'));
    }
}
