<?php

namespace Tests\Feature\Panel\Mail;

use App\Mail\TestMail;
use App\Models\MailOptOut;
use App\Services\Mail\SchedulerHeartbeat;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Panel\PanelTestCase;

class MailSettingsTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->actingAs($this->panelUser('justin'));
    }

    public function test_the_settings_are_shown_without_the_password(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'mail.example.org',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'loginnaam',
            'mail.mailers.smtp.password' => 'zeer-geheim',
            'mail.from.address' => 'info@example.org',
        ]);
        SchedulerHeartbeat::record();

        $this->get(route('panel.settings.index'))
            ->assertOk()
            ->assertSee('mail.example.org:587')
            ->assertSee('info@example.org')
            ->assertSee('Liep voor het laatst op')
            ->assertDontSee('zeer-geheim')
            ->assertDontSee('loginnaam')
            ->assertDontSee('niet echt verstuurd')
            ->assertDontSee('De planner heeft de laatste 5 minuten niet gelopen');
    }

    public function test_a_mailer_that_delivers_nothing_and_a_missing_scheduler_are_warned_about(): void
    {
        foreach (['log', 'array'] as $mailer) {
            config(['mail.default' => $mailer]);

            $this->get(route('panel.settings.index'))
                ->assertSee('E-mail wordt niet echt verstuurd')
                ->assertSee('De planner heeft de laatste 5 minuten niet gelopen')
                ->assertSee('Heeft nog niet gelopen');
        }
    }

    public function test_the_test_mail(): void
    {
        $this->post(route('panel.mail.test'), ['email' => 'mij@example.com'])
            ->assertSessionHas('success', 'De testmail is verwerkt, maar niet echt verstuurd: de mailer levert niets af.');

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('mij@example.com'));

        $this->post(route('panel.mail.test'), ['email' => 'x'])->assertSessionHasErrors('email');
        Mail::assertSentCount(1);
    }

    public function test_the_test_mail_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('panel.mail.test'), ['email' => 'mij@example.com'])->assertRedirect();
        }

        $this->post(route('panel.mail.test'), ['email' => 'mij@example.com'])->assertTooManyRequests();
    }

    public function test_opt_outs_are_counted_listed_and_searched(): void
    {
        MailOptOut::add('anna@example.com');
        MailOptOut::add('bert@example.com');
        MailOptOut::add('a%b@example.com');

        $this->get(route('panel.opt-outs.index'))
            ->assertOk()
            ->assertSee('3 adressen krijgen geen mailings')
            ->assertSee('anna@example.com')
            ->assertSee('bert@example.com');

        $this->get(route('panel.opt-outs.index', ['search' => 'ANNA']))
            ->assertSee('anna@example.com')
            ->assertDontSee('bert@example.com');

        // A wildcard is searched for literally.
        $this->get(route('panel.opt-outs.index', ['search' => '%']))
            ->assertSee('a%b@example.com')
            ->assertDontSee('anna@example.com');

        $this->get(route('panel.opt-outs.index').'?search[]=x')->assertOk();
    }

    public function test_adding_an_address_by_hand_and_removing_it(): void
    {
        $this->post(route('panel.opt-outs.store'), ['email' => 'Anna@Example.com'])
            ->assertRedirect(route('panel.opt-outs.index'))
            ->assertSessionHas('success', 'anna@example.com krijgt geen mailings meer.');

        $this->post(route('panel.opt-outs.store'), ['email' => 'anna@example.com'])
            ->assertSessionHas('success', 'anna@example.com stond al op de lijst.');

        $optOut = MailOptOut::query()->sole();
        $this->delete(route('panel.opt-outs.destroy', $optOut))->assertSessionHas('success');

        $this->assertModelMissing($optOut);
    }

    public function test_an_invalid_address_is_not_added(): void
    {
        $this->post(route('panel.opt-outs.store'), ['email' => 'geen adres'])->assertSessionHasErrors('email');

        $this->assertSame(0, MailOptOut::query()->count());
    }
}
