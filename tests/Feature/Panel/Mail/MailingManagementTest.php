<?php

namespace Tests\Feature\Panel\Mail;

use App\Enums\MailingAudience;
use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use App\Jobs\SendMailing;
use App\Mail\MailingMail;
use App\Models\Event;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use App\Models\Signup;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Panel\PanelTestCase;

class MailingManagementTest extends PanelTestCase
{
    private Event $current;

    private Event $past;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Queue::fake();
        $this->actingAs($this->panelUser('justin'));
        $this->current = $this->activeEvent();
        $this->past = Event::factory()->create(['starts_at' => now()->subMonths(6), 'name' => 'Voorjaarseditie']);
    }

    public function test_the_overview_shows_status_and_progress(): void
    {
        $draft = Mailing::factory()->create(['subject' => 'Nog een concept']);
        $sent = $this->mailing(MailingStatus::Sent, ['subject' => 'Al weg']);
        MailingRecipient::factory()->count(2)->for($sent)->create(['status' => MailingRecipientStatus::Sent]);
        MailingRecipient::factory()->for($sent)->create(['status' => MailingRecipientStatus::Failed]);
        MailOptOut::factory()->count(3)->create();

        $this->get(route('panel.mailings.index'))
            ->assertOk()
            ->assertSeeInOrder(['Al weg', 'Verstuurd', '2 van 3', '(1 mislukt)'])
            ->assertSee('Nog een concept')
            ->assertSee('Concept')
            ->assertSee('Uitschrijvingen (3)')
            ->assertSee(route('panel.mailings.edit', $draft))
            ->assertDontSee(route('panel.mailings.edit', $sent));
    }

    public function test_the_overview_without_mailings(): void
    {
        $this->get(route('panel.mailings.index'))->assertOk()->assertSee('Nog geen mailings.');
    }

    public function test_a_draft_is_created_and_an_edition_only_kept_for_that_audience(): void
    {
        $this->get(route('panel.mailings.create'))->assertOk()->assertSee('{voornaam}');

        $this->post(route('panel.mailings.store'), $this->input(['audience' => 'previous', 'event_id' => $this->past->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('panel.mailings.show', Mailing::query()->sole()));

        $mailing = Mailing::query()->sole();
        $this->assertSame(MailingStatus::Draft, $mailing->status);
        $this->assertNull($mailing->event_id);
        $this->assertNull($mailing->button_url);
        $this->assertTrue($mailing->exclude_current);
        $this->assertSame(auth()->id(), $mailing->created_by);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalid(): array
    {
        return [
            'no subject' => [['subject' => ''], 'subject'],
            'no text' => [['body' => ''], 'body'],
            'unknown audience' => [['audience' => 'everyone'], 'audience'],
            'edition audience without edition' => [['audience' => 'edition', 'event_id' => ''], 'event_id'],
            'unknown edition' => [['audience' => 'edition', 'event_id' => 999], 'event_id'],
            'script link' => [['button_label' => 'Klik', 'button_url' => 'javascript:alert(1)'], 'button_url'],
            'label without link' => [['button_label' => 'Klik'], 'button_url'],
            'link without label' => [['button_url' => 'https://example.com'], 'button_label'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_input_is_refused(array $input, string $field): void
    {
        $this->post(route('panel.mailings.store'), $this->input($input))->assertSessionHasErrors($field);

        $this->assertSame(0, Mailing::query()->count());
    }

    public function test_a_draft_can_be_changed_and_deleted(): void
    {
        $mailing = Mailing::factory()->create();

        $this->get(route('panel.mailings.edit', $mailing))->assertOk();
        $this->put(route('panel.mailings.update', $mailing), $this->input(['subject' => 'Nieuw onderwerp', 'exclude_current' => null]))
            ->assertRedirect(route('panel.mailings.show', $mailing));

        $this->assertSame('Nieuw onderwerp', $mailing->refresh()->subject);
        $this->assertFalse($mailing->exclude_current);

        $this->delete(route('panel.mailings.destroy', $mailing))->assertRedirect(route('panel.mailings.index'));
        $this->assertModelMissing($mailing);
    }

    /** @return array<string, array{MailingStatus}> */
    public static function started(): array
    {
        return [
            'sending' => [MailingStatus::Sending],
            'paused' => [MailingStatus::Paused],
            'sent' => [MailingStatus::Sent],
        ];
    }

    #[DataProvider('started')]
    public function test_a_started_mailing_cannot_be_changed_deleted_or_sent_again(MailingStatus $status): void
    {
        $this->pastSignups(1);
        $mailing = $this->mailing($status, ['subject' => 'Vast']);
        $show = route('panel.mailings.show', $mailing);

        $this->get($show)->assertOk()->assertDontSee(route('panel.mailings.confirm', $mailing));
        $this->get(route('panel.mailings.edit', $mailing))->assertRedirect($show)->assertSessionHas('error');
        $this->put(route('panel.mailings.update', $mailing), $this->input(['subject' => 'Anders']))->assertRedirect($show)->assertSessionHas('error');
        $this->delete(route('panel.mailings.destroy', $mailing))->assertRedirect($show)->assertSessionHas('error');
        $this->get(route('panel.mailings.confirm', $mailing))->assertRedirect($show)->assertSessionHas('error');
        $this->post(route('panel.mailings.send', $mailing), ['count' => 1, 'content' => 'x', 'confirmation' => '1'])
            ->assertRedirect($show)->assertSessionHas('error');

        $this->assertSame('Vast', $mailing->refresh()->subject);
        $this->assertSame($status, $mailing->status);
        $this->assertSame(0, $mailing->recipients()->count());
        Queue::assertNothingPushed();
    }

    public function test_the_draft_page_shows_who_and_how_many(): void
    {
        $this->pastSignups(2);
        $mailing = Mailing::factory()->create();

        $this->get(route('panel.mailings.show', $mailing))
            ->assertOk()
            ->assertSee('Iedereen die zich voor een eerdere editie heeft ingeschreven, behalve wie al voor '.$this->current->name)
            ->assertViewHas('count', 2)
            ->assertSee('sandbox=""', false);
    }

    public function test_the_preview_cannot_carry_markup_or_scripts(): void
    {
        $mailing = Mailing::factory()->create([
            'subject' => '"><script>alert(1)</script>',
            'body' => "Hoi {voornaam}\n\n<script>alert(2)</script>\n\n<img src=x onerror=alert(3)>\n\n[klik](javascript:alert(4))",
        ]);

        $response = $this->get(route('panel.mailings.show', $mailing))->assertOk();
        $preview = $response->viewData('preview');

        $this->assertStringNotContainsString('<script', $preview);
        $this->assertStringNotContainsString('onerror', $preview);
        $this->assertStringNotContainsString('javascript:', $preview);
        $this->assertStringContainsString('Hoi Voornaam', $preview);
        // In the page itself the whole preview is an escaped attribute value.
        $response->assertDontSee('<script>alert', false)
            ->assertSee('srcdoc="&lt;!doctype html&gt;', false);
    }

    public function test_a_test_mail_goes_to_the_typed_address_only(): void
    {
        $this->pastSignups(3);
        $mailing = Mailing::factory()->create();

        $this->post(route('panel.mailings.test', $mailing), ['email' => 'mij@example.com'])
            ->assertSessionHas('success');

        Mail::assertSent(MailingMail::class, fn (MailingMail $mail) => $mail->hasTo('mij@example.com') && $mail->recipient === null);
        Mail::assertSentCount(1);
        $this->assertSame(MailingStatus::Draft, $mailing->refresh()->status);
    }

    public function test_a_test_mail_needs_a_valid_address(): void
    {
        $mailing = Mailing::factory()->create();

        $this->post(route('panel.mailings.test', $mailing), ['email' => 'geen adres'])->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }

    public function test_test_mails_are_throttled(): void
    {
        $mailing = Mailing::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('panel.mailings.test', $mailing), ['email' => 'mij@example.com'])->assertRedirect();
        }

        $this->post(route('panel.mailings.test', $mailing), ['email' => 'mij@example.com'])->assertTooManyRequests();
        Mail::assertSentCount(5);
    }

    public function test_a_failing_test_mail_does_not_show_what_the_server_said(): void
    {
        $mailing = Mailing::factory()->create();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('535 wachtwoord geheim123 voor gebruiker admin'));

        $this->post(route('panel.mailings.test', $mailing), ['email' => 'mij@example.com'])
            ->assertSessionHas('error', 'De testmail is niet verstuurd (RuntimeException). Controleer de mailinstellingen.');
    }

    public function test_the_confirmation_page_shows_subject_audience_and_exact_number(): void
    {
        $this->pastSignups(3);
        $mailing = Mailing::factory()->create(['subject' => 'Kom je weer?']);

        $this->get(route('panel.mailings.confirm', $mailing))
            ->assertOk()
            ->assertSee('Kom je weer?')
            ->assertSee('Iedereen die zich voor een eerdere editie')
            ->assertViewHas('count', 3)
            ->assertSee('Typ 3 om te bevestigen')
            ->assertSee('name="count" value="3"', false);
    }

    public function test_sending_after_typing_the_number(): void
    {
        $this->pastSignups(3);
        $mailing = Mailing::factory()->create();

        $this->post(route('panel.mailings.send', $mailing), $this->confirmation($mailing, '3'))
            ->assertRedirect(route('panel.mailings.show', $mailing))
            ->assertSessionHas('success');

        $this->assertSame(MailingStatus::Sending, $mailing->refresh()->status);
        $this->assertSame(3, $mailing->recipients()->count());
        Queue::assertPushed(SendMailing::class, 1);
        Mail::assertNothingSent();
    }

    public function test_a_wrong_number_sends_nothing(): void
    {
        $this->pastSignups(3);
        $mailing = Mailing::factory()->create();

        $this->post(route('panel.mailings.send', $mailing), $this->confirmation($mailing, '2'))
            ->assertRedirect(route('panel.mailings.confirm', $mailing))
            ->assertSessionHasErrors('confirmation');

        $this->assertNotSent($mailing);
    }

    public function test_no_number_sends_nothing(): void
    {
        $this->pastSignups(1);
        $mailing = Mailing::factory()->create();

        $this->post(route('panel.mailings.send', $mailing), $this->confirmation($mailing, ''))->assertSessionHasErrors('confirmation');

        $this->assertNotSent($mailing);
    }

    public function test_a_changed_number_sends_nothing_and_shows_the_new_number(): void
    {
        $this->pastSignups(2);
        $mailing = Mailing::factory()->create();
        $opened = $this->confirmation($mailing, '2');
        $this->pastSignups(1);

        $this->post(route('panel.mailings.send', $mailing), $opened)
            ->assertRedirect(route('panel.mailings.confirm', $mailing))
            ->assertSessionHas('error', 'Het aantal ontvangers is veranderd van 2 naar 3. Er is niets verstuurd.');

        $this->assertNotSent($mailing);
    }

    public function test_a_draft_changed_after_opening_the_page_is_not_sent(): void
    {
        $this->pastSignups(2);
        $mailing = Mailing::factory()->create();
        $opened = $this->confirmation($mailing, '2');
        $mailing->update(['body' => 'Heel iets anders']);

        $this->post(route('panel.mailings.send', $mailing), $opened)
            ->assertRedirect(route('panel.mailings.confirm', $mailing))
            ->assertSessionHas('error');

        $this->assertNotSent($mailing);
    }

    public function test_nobody_to_send_to(): void
    {
        $mailing = Mailing::factory()->create();

        $this->get(route('panel.mailings.confirm', $mailing))
            ->assertSee('Er is niemand om naar te versturen.')
            ->assertDontSee('name="confirmation"', false);
        $this->post(route('panel.mailings.send', $mailing), $this->confirmation($mailing, '0'))->assertSessionHas('error');

        $this->assertNotSent($mailing);
    }

    public function test_pausing_and_resuming(): void
    {
        $mailing = $this->mailing(MailingStatus::Sending);
        MailingRecipient::factory()->for($mailing)->create();

        $this->post(route('panel.mailings.pause', $mailing))->assertSessionHas('success');
        $this->assertSame(MailingStatus::Paused, $mailing->refresh()->status);
        $this->get(route('panel.mailings.show', $mailing))->assertSee('Hervatten')->assertDontSee('Pauzeren');

        $this->post(route('panel.mailings.resume', $mailing))->assertSessionHas('success');
        $this->assertSame(MailingStatus::Sending, $mailing->refresh()->status);
        Queue::assertPushed(SendMailing::class, 1);
    }

    public function test_status_actions_in_the_wrong_state_do_nothing(): void
    {
        $draft = Mailing::factory()->create();

        foreach (['pause', 'resume', 'retry'] as $action) {
            $this->post(route("panel.mailings.{$action}", $draft))->assertSessionHas('error');
        }

        $this->assertSame(MailingStatus::Draft, $draft->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_failed_mails_are_listed_and_can_be_retried(): void
    {
        $mailing = $this->mailing(MailingStatus::Sent);
        MailingRecipient::factory()->for($mailing)->create(['status' => MailingRecipientStatus::Sent]);
        $failed = MailingRecipient::factory()->for($mailing)->create([
            'email' => 'kapot@example.com',
            'status' => MailingRecipientStatus::Failed,
            'error' => '<b>mislukt</b>',
        ]);

        $this->get(route('panel.mailings.show', $mailing))
            ->assertSee('1 van 2 verstuurd')
            ->assertSee('kapot@example.com')
            ->assertDontSee('<b>mislukt</b>', false);

        $this->post(route('panel.mailings.retry', $mailing))->assertSessionHas('success');

        $this->assertSame(MailingRecipientStatus::Pending, $failed->refresh()->status);
        $this->assertSame(MailingStatus::Sending, $mailing->refresh()->status);
    }

    public function test_duplicating_gives_a_new_draft(): void
    {
        $mailing = $this->mailing(MailingStatus::Sent, ['subject' => 'Opnieuw', 'audience' => MailingAudience::Consented]);

        $response = $this->post(route('panel.mailings.duplicate', $mailing));

        $copy = Mailing::query()->whereKeyNot($mailing->id)->sole();
        $response->assertRedirect(route('panel.mailings.edit', $copy));
        $this->assertSame(['Opnieuw', MailingStatus::Draft, MailingAudience::Consented], [$copy->subject, $copy->status, $copy->audience]);
    }

    /** @return array<string, mixed> */
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'audience' => 'previous',
            'event_id' => '',
            'exclude_current' => '1',
            'subject' => 'Nieuws over {editie}',
            'body' => 'Hoi {voornaam}',
            'button_label' => '',
            'button_url' => '',
        ];
    }

    private function mailing(MailingStatus $status, array $attributes = []): Mailing
    {
        $mailing = Mailing::factory()->create($attributes);
        $mailing->forceFill(['status' => $status])->save();

        return $mailing;
    }

    private function pastSignups(int $count): void
    {
        Signup::factory()->count($count)->for($this->past)->create(['classroom_id' => null]);
    }

    /** What the confirmation page posts, taken from the page as it is now. */
    private function confirmation(Mailing $mailing, string $typed): array
    {
        $page = $this->get(route('panel.mailings.confirm', $mailing));

        return ['count' => $page->viewData('count'), 'content' => $page->viewData('content'), 'confirmation' => $typed];
    }

    private function assertNotSent(Mailing $mailing): void
    {
        $this->assertSame(MailingStatus::Draft, $mailing->refresh()->status);
        $this->assertSame(0, $mailing->recipients()->count());
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_the_button_accepts_a_page_of_the_website(): void
    {
        config(['app.url' => 'https://nacht.example.test/']);

        $this->post(route('panel.mailings.store'), $this->input(['button_label' => 'Inschrijven', 'button_url' => '/inschrijven']))
            ->assertSessionHasNoErrors();

        $this->assertSame('https://nacht.example.test/inschrijven', Mailing::query()->sole()->button_url);
    }

    public function test_the_button_does_not_accept_another_site_as_a_path(): void
    {
        foreach (['//elsewhere.example', '/\\elsewhere.example', 'javascript:alert(1)', 'inschrijven'] as $url) {
            $this->post(route('panel.mailings.store'), $this->input(['button_label' => 'Ga', 'button_url' => $url]))
                ->assertSessionHasErrors('button_url');
        }
    }
}
