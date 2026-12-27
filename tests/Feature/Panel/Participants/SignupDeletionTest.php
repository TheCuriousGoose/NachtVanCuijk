<?php

namespace Tests\Feature\Panel\Participants;

use App\Enums\MailingRecipientStatus;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use App\Models\Signup;
use App\Services\Mail\MailingSender;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Panel\PanelTestCase;

class SignupDeletionTest extends PanelTestCase
{
    private function recipient(string $email, MailingRecipientStatus $status, ?string $error = null): MailingRecipient
    {
        $recipient = MailingRecipient::factory()->create(['email' => $email, 'first_name' => 'Mila']);
        $recipient->forceFill(['status' => $status, 'error' => $error])->save();

        return $recipient;
    }

    private function deleteSignup(Signup $signup): void
    {
        $this->actingAs($this->panelUser())->delete(route('panel.signups.destroy', $signup))->assertRedirect();
    }

    public function test_the_name_and_address_leave_the_mailings_and_the_rows_stay(): void
    {
        $signup = $this->signup($this->activeEvent(), ['email' => 'mila@example.test']);
        $sent = $this->recipient('Mila@example.test', MailingRecipientStatus::Sent);
        $waiting = $this->recipient('mila@example.test', MailingRecipientStatus::Pending);
        $failed = $this->recipient('mila@example.test', MailingRecipientStatus::Failed, 'mila@example.test weigert');
        $other = $this->recipient('ander@example.test', MailingRecipientStatus::Sent);
        MailOptOut::factory()->create(['email' => 'mila@example.test']);

        $this->deleteSignup($signup);

        $this->assertSame(4, MailingRecipient::query()->count());
        $this->assertSame(0, MailingRecipient::query()->whereRaw('lower(email) = ?', ['mila@example.test'])->count());
        foreach ([$sent, $waiting, $failed] as $recipient) {
            $recipient->refresh();
            $this->assertSame('inschrijving-'.$recipient->id.'@verwijderd.invalid', $recipient->email);
            $this->assertSame('', $recipient->first_name);
        }
        $this->assertSame(MailingRecipientStatus::Sent, $sent->status);
        $this->assertSame(MailingRecipientStatus::Skipped, $waiting->status);
        $this->assertSame(MailingRecipientStatus::Failed, $failed->status);
        $this->assertStringNotContainsString('mila', (string) $failed->error);
        $this->assertSame('ander@example.test', $other->fresh()->email);
        $this->assertSame(1, MailOptOut::query()->where('email', 'mila@example.test')->count());
    }

    public function test_an_address_that_still_has_a_signup_is_left_alone(): void
    {
        $event = $this->activeEvent();
        $signup = $this->signup($event, ['email' => 'mila@example.test']);
        $this->signup($event, ['email' => 'MILA@example.test']);
        $recipient = $this->recipient('mila@example.test', MailingRecipientStatus::Sent);

        $this->deleteSignup($signup);

        $this->assertSame('mila@example.test', $recipient->fresh()->email);
    }

    public function test_a_removed_address_is_not_tried_again(): void
    {
        Queue::fake();
        $signup = $this->signup($this->activeEvent(), ['email' => 'mila@example.test']);
        $recipient = $this->recipient('mila@example.test', MailingRecipientStatus::Failed, 'mislukt');
        $recipient->mailing->forceFill(['status' => 'sent'])->save();
        $this->deleteSignup($signup);

        $this->assertSame(0, app(MailingSender::class)->retryFailed($recipient->mailing));
        $this->assertSame(MailingRecipientStatus::Failed, $recipient->fresh()->status);
    }
}
