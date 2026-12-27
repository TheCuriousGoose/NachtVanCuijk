<?php

namespace Tests\Feature\Mail;

use App\Enums\BlockPage;
use App\Mail\MailingMail;
use App\Models\HiddenEventPage;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use App\Services\Participants\Signups;
use App\Services\Settings\SiteSettings;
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

    public function test_a_link_of_a_deleted_signup_says_so_and_stores_no_placeholder(): void
    {
        $url = MailingMail::unsubscribeUrl($this->recipient);
        app(Signups::class)->delete($this->signup($this->current, 'jan@example.com'));

        $this->post($url)->assertOk();
        $this->assertSame([], MailOptOut::pluck('email')->all());

        $this->get($url)->assertOk()
            ->assertSee('Je gegevens zijn al verwijderd')
            ->assertSee('href="'.route('contact').'"', false)
            ->assertDontSee('method="post"', false)
            ->assertDontSee('verwijderd.invalid');
        $this->post($url)->assertOk()
            ->assertSee('Je gegevens zijn al verwijderd')
            ->assertDontSee('Je bent uitgeschreven');

        $this->assertSame([], MailOptOut::pluck('email')->all());
    }

    public function test_without_a_contact_page_the_mail_address_is_offered(): void
    {
        $url = MailingMail::unsubscribeUrl($this->recipient);
        app(Signups::class)->delete($this->signup($this->current, 'jan@example.com'));
        HiddenEventPage::create(['event_id' => $this->current->getKey(), 'page' => BlockPage::Contact->value]);

        $this->get($url)->assertOk()
            ->assertSee('href="mailto:'.app(SiteSettings::class)->publicEmail().'"', false);
    }

    public function test_unsigned_and_altered_links_are_refused(): void
    {
        $other = MailingRecipient::factory()->create(['email' => 'kim@example.com']);
        $url = MailingMail::unsubscribeUrl($this->recipient);

        foreach ([
            url("/unsubscribe/{$this->recipient->id}"),
            str_replace("/unsubscribe/{$this->recipient->id}?", "/unsubscribe/{$other->id}?", $url),
            $url.'0',
            $url.'&extra=1',
        ] as $bad) {
            $this->get($bad)->assertForbidden();
            $this->post($bad)->assertForbidden();
        }

        $this->assertSame(0, MailOptOut::count());
    }

    public function test_parameters_of_mail_and_ad_tools_do_not_break_the_link(): void
    {
        $url = MailingMail::unsubscribeUrl($this->recipient).'&utm_source=mail&utm_medium=email&utm_campaign=x&gclid=1&fbclid=2';

        $this->get($url)->assertOk();
        $this->post($url)->assertOk();
        $this->assertSame(1, MailOptOut::count());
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

        $this->post('/contact', ['name' => 'x'])->assertStatus(419);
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
