<?php

namespace Tests\Feature\Panel\Participants;

use App\Mail\SignupConfirmation;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Feature\Panel\PanelTestCase;

class SignupConfirmationTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->panelUser('justin'));
    }

    public function test_the_edit_page_shows_the_state_and_resends(): void
    {
        Mail::fake();
        $signup = $this->signup($this->activeEvent(), ['email' => 'anna@example.com']);
        $edit = route('panel.signups.edit', $signup);

        $this->get($edit)->assertSee('Niet verstuurd')->assertSee('Nu versturen');

        $this->from($edit)->post(route('panel.signups.confirmation', $signup))
            ->assertRedirect($edit)
            ->assertSessionHas('success');

        Mail::assertSent(SignupConfirmation::class, fn (SignupConfirmation $mail) => $mail->hasTo('anna@example.com'));
        $this->assertNotNull($signup->refresh()->confirmation_sent_at);
        $this->get($edit)->assertSee('Opnieuw versturen')->assertDontSee('Niet verstuurd');
    }

    public function test_a_failure_is_shown_and_can_be_retried_from_the_list(): void
    {
        $event = $this->activeEvent();
        $failed = $this->signup($event, ['first_name' => 'Mislukte']);
        $sent = $this->signup($event, ['first_name' => 'Gelukte']);
        $failed->forceFill(['confirmation_failed_at' => now()])->save();
        $sent->forceFill(['confirmation_sent_at' => now()])->save();

        $this->get(route('panel.signups.index'))
            ->assertSee('Bevestiging mislukt')
            ->assertSee(route('panel.signups.confirmation', $failed->id))
            ->assertDontSee(route('panel.signups.confirmation', $sent->id));

        Mail::shouldReceive('to')->andThrow(new RuntimeException('geheim'));

        $this->from(route('panel.signups.index'))->post(route('panel.signups.confirmation', $failed))
            ->assertRedirect(route('panel.signups.index'))
            ->assertSessionHas('error', fn (string $message) => ! str_contains($message, 'geheim'));
    }

    public function test_the_list_filters_on_the_confirmation_state(): void
    {
        $event = $this->activeEvent();
        $this->signup($event, ['first_name' => 'Mislukte'])->forceFill(['confirmation_failed_at' => now()])->save();
        $this->signup($event, ['first_name' => 'Gelukte'])->forceFill(['confirmation_sent_at' => now()])->save();
        $this->signup($event, ['first_name' => 'Wachtende']);

        foreach (['failed' => 'Mislukte', 'sent' => 'Gelukte', 'none' => 'Wachtende'] as $state => $name) {
            $this->get(route('panel.signups.index', ['confirmation' => $state]))
                ->assertViewHas('signups', fn ($signups) => $signups->pluck('first_name')->all() === [$name]);
        }

        $this->get(route('panel.signups.index', ['confirmation' => 'alles']))->assertRedirect(route('panel.signups.index'));
    }

    public function test_resending_is_throttled(): void
    {
        Mail::fake();
        $signup = $this->signup($this->activeEvent());

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('panel.signups.confirmation', $signup))->assertRedirect();
        }

        $this->post(route('panel.signups.confirmation', $signup))->assertTooManyRequests();
        Mail::assertSentCount(10);
    }
}
