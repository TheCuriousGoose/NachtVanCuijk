<?php

namespace Tests\Feature\Settings;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Mail\ContactMessageReceived;
use App\Mail\SignupConfirmation;
use App\Mail\TestMail;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\SiteSettings;
use App\Support\Content\EditionText;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\Email;
use Tests\Feature\Mail\CreatesAudiences;
use Tests\Feature\Public\PublicTestCase;

/** A changed setting shows everywhere the value used to be fixed. */
class SiteSettingsEffectTest extends PublicTestCase
{
    use CreatesAudiences;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests look at the real messages of the array mailer, so the fake goes again.
        $this->app->forgetInstance('mail.manager');
        Mail::clearResolvedInstance('mail.manager');
        config([
            'mail.from' => ['address' => 'info@example.org', 'name' => 'Nacht Van Cuijk'],
            'mail.reply_to' => ['address' => 'env-antwoord@example.org', 'name' => 'Uit env'],
            'mail.contact.address' => 'env@example.com',
        ]);
    }

    private function save(array $values): void
    {
        app(SiteSettings::class)->save($values);
    }

    private function lastMail(): Email
    {
        $mails = $this->sentMails();

        return end($mails);
    }

    private function confirmation(): SignupConfirmation
    {
        $event = $this->currentEvent();

        return new SignupConfirmation($this->signup($event, 'jan@example.com'));
    }

    public function test_the_links_in_the_footer_and_on_the_signup_page_follow_the_settings(): void
    {
        $this->currentEvent();
        $this->save(['discord_url' => 'https://discord.gg/nieuw', 'facebook_url' => '']);

        foreach (['/', '/signup', '/contact'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('href="https://discord.gg/nieuw"', false)
                ->assertDontSee('3zhYPS3gZM', false)
                ->assertDontSee('href="https://www.facebook.com', false);
        }

        $this->save(['discord_url' => '']);
        $this->get('/signup')->assertDontSee('discord.gg', false)->assertDontSee('Open onze Discord');
        // A link of a block to an empty setting disappears too.
        $this->get('/contact')->assertDontSee('Open onze Discord');
    }

    public function test_a_chosen_name_shows_in_the_messages_on_the_forms(): void
    {
        $this->currentEvent();
        $this->post(route('competitions.store'), ['email' => 'onbekend@example.com'])
            ->assertSessionHasErrors(['email' => 'Meld je eerst aan voor Nacht van Cuijk voordat je jezelf aanmeldt voor een competitie']);

        $this->save(['organisation_name' => 'LAN Cuijk']);

        $this->post(route('competitions.store'), ['email' => 'onbekend@example.com'])
            ->assertSessionHasErrors(['email' => 'Meld je eerst aan voor LAN Cuijk voordat je jezelf aanmeldt voor een competitie']);
    }

    public function test_placeholders_work_as_text_as_link_and_in_a_button(): void
    {
        $event = $this->currentEvent();
        $block = $event->blocks()->forPage(BlockPage::About)->where('type', BlockType::TextImage->value)->first();
        $block->update([
            'body' => "Kijk op [onze Instagram]({instagram}) of mail [ons](mailto:{email}).\n\n[Facebook]({facebook})\n\nAdres: {email}",
            'button_label' => 'Naar Discord',
            'button_url' => '{discord}',
        ]);

        $this->get('/about')
            ->assertSee('href="https://www.instagram.com/nachtvancuijk/">onze Instagram</a>', false)
            ->assertSee('href="mailto:info@denachtvancuijk.nl">ons</a>', false)
            ->assertSee('href="https://www.facebook.com/NachtvanCuijk/">Facebook</a>', false)
            ->assertSee('Adres: info@denachtvancuijk.nl')
            ->assertSee('href="https://discord.gg/3zhYPS3gZM"', false)
            ->assertSee('Naar Discord')
            ->assertDontSee('%7B', false);

        $this->save(['instagram_url' => '', 'facebook_url' => '', 'public_email' => '', 'discord_url' => '']);

        $this->get('/about')
            ->assertSee('Kijk op onze Instagram of mail ons.')
            ->assertDontSee('Naar Discord')
            // The paragraph that was only a link is gone, not left as a lonely word.
            ->assertDontSee('<p>Facebook</p>', false)
            ->assertDontSee('%7B', false)
            ->assertDontSee('mailto:', false);
    }

    public function test_a_placeholder_link_can_never_become_something_else(): void
    {
        // A row changed by hand: not https, so it counts as empty.
        Setting::create(['key' => 'discord_url', 'value' => 'javascript:alert(1)']);

        $this->assertNull(EditionText::link('{discord}'));
        $this->assertSame('', EditionText::plain('{discord}', null));
        $this->assertStringNotContainsString('javascript', (string) EditionText::html('[klik]({discord}) [en](mailto:{discord})', null));
    }

    public function test_the_location_is_used_for_new_editions_the_footer_and_the_texts(): void
    {
        $this->save(['location_name' => 'Sporthal De Kwel', 'location_address' => 'Sportlaan 1']);

        $this->get('/')->assertSee('Sporthal De Kwel<br>Sportlaan 1', false);
        $this->assertSame('Sporthal De Kwel, Sportlaan 1', EditionText::plain('{locatie}, {adres}', null));

        $event = $this->currentEvent(['location_name' => null, 'location_address' => null]);
        $this->assertSame('Sporthal De Kwel', $event->location_label);

        // An edition with its own place keeps it; a new one gets the chosen one.
        $event->update(['location_name' => 'Eigen zaal']);
        $this->actingAs(User::factory()->create())
            ->get(route('panel.events.create'))
            ->assertSee('value="Sporthal De Kwel"', false)
            ->assertSee('value="Sportlaan 1"', false);
    }

    public function test_the_name_is_used_in_titles_subjects_and_mails(): void
    {
        $this->save(['organisation_name' => 'LAN Cuijk']);

        $this->get('/signup')->assertSee('<title>Inschrijven - LAN Cuijk</title>', false);

        Mail::to('a@example.com')->send(new TestMail);
        $mail = $this->lastMail();
        $this->assertSame('LAN Cuijk - Testmail', $mail->getSubject());
        $this->assertStringContainsString('alt="LAN Cuijk"', $mail->getHtmlBody());

        Mail::to('jan@example.com')->send($this->confirmation());
        $this->assertSame('LAN Cuijk - Inschrijving', $this->lastMail()->getSubject());
        $this->assertStringContainsString('Team LAN Cuijk', $this->lastMail()->getTextBody());
    }

    public function test_mails_use_the_sender_reply_address_and_links_of_the_moment_they_are_sent(): void
    {
        $mail = $this->confirmation();

        Mail::to('jan@example.com')->send(clone $mail);
        $sent = $this->lastMail();
        $this->assertSame(['info@example.org', 'Nacht Van Cuijk'], [$sent->getFrom()[0]->getAddress(), $sent->getFrom()[0]->getName()]);
        $this->assertSame(['env-antwoord@example.org'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));
        $this->assertStringContainsString('mailto:info@denachtvancuijk.nl', $sent->getHtmlBody());

        // Changed after the mail object was made, as with a mail that waits in the queue.
        $this->save(['sender_name' => 'Team LAN', 'reply_to_address' => 'nieuw@example.org', 'public_email' => 'vragen@example.org', 'discord_url' => 'https://discord.gg/nieuw']);
        Mail::to('jan@example.com')->send(clone $mail);

        $sent = $this->lastMail();
        $this->assertSame(['info@example.org', 'Team LAN'], [$sent->getFrom()[0]->getAddress(), $sent->getFrom()[0]->getName()]);
        $this->assertSame(['nieuw@example.org'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));
        foreach ([$sent->getHtmlBody(), $sent->getTextBody()] as $body) {
            $this->assertStringContainsString('vragen@example.org', $body);
            $this->assertStringContainsString('https://discord.gg/nieuw', $body);
            $this->assertStringNotContainsString('3zhYPS3gZM', $body);
        }
    }

    public function test_emptied_reply_address_links_and_public_address_leave_the_mail(): void
    {
        $this->save(['reply_to_address' => '', 'public_email' => '', 'discord_url' => '']);

        Mail::to('jan@example.com')->send($this->confirmation());

        $sent = $this->lastMail();
        $this->assertSame([], $sent->getReplyTo());
        foreach ([$sent->getHtmlBody(), $sent->getTextBody()] as $body) {
            $this->assertStringNotContainsString('discord', $body);
            $this->assertStringNotContainsString('@denachtvancuijk.nl', $body);
        }
    }

    public function test_a_queued_mail_reads_the_settings_again(): void
    {
        config(['queue.default' => 'database']);
        // Read now, as a long running worker may have done before the change.
        $this->assertSame('Nacht Van Cuijk', app(SiteSettings::class)->senderName());
        Mail::to('a@example.com')->queue(new TestMail);
        // Written around the service, as another process would.
        Setting::create(['key' => 'sender_name', 'value' => 'Later']);

        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame('Later', $this->lastMail()->getFrom()[0]->getName());
    }

    public function test_messages_go_to_every_address_and_answers_to_the_visitor(): void
    {
        $this->currentEvent();
        $this->save(['contact_addresses' => "een@example.com\ntwee@example.com"]);
        $input = ['name' => 'Jan', 'email' => 'jan@example.com', 'message' => 'Hoi', 'website' => ''];

        $this->post('/contact', $input)->assertRedirect();

        $sent = $this->lastMail();
        $this->assertSame(['een@example.com', 'twee@example.com'], array_map(fn ($address) => $address->getAddress(), $sent->getTo()));
        $this->assertSame(['jan@example.com'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));

        $this->save(['contact_addresses' => '']);
        $this->post('/contact', $input)->assertRedirect();

        $this->assertCount(1, $this->sentMails());
        $this->assertSame(2, ContactMessage::count());
    }

    public function test_the_contact_mail_keeps_the_visitor_as_reply_address(): void
    {
        $this->save(['reply_to_address' => 'nieuw@example.org']);

        Mail::to('a@example.com')->send(new ContactMessageReceived(ContactMessage::factory()->create(['email' => 'piet@example.com'])));

        $this->assertSame(['piet@example.com'], array_map(fn ($address) => $address->getAddress(), $this->lastMail()->getReplyTo()));
    }

    public function test_the_site_still_shows_when_the_settings_cannot_be_read(): void
    {
        $this->currentEvent();
        Schema::drop('settings');
        app(SiteSettings::class)->forget();

        $this->get('/')->assertOk()->assertSee('https://discord.gg/3zhYPS3gZM', false);
    }
}
