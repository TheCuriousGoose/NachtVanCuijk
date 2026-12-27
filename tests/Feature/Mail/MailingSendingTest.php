<?php

namespace Tests\Feature\Mail;

use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use App\Jobs\SendMailing;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use App\Models\Signup;
use App\Services\Mail\Audience;
use App\Services\Mail\MailingSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class MailingSendingTest extends TestCase
{
    use CreatesAudiences;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createEditions();
    }

    public function test_the_database_queue_sends_the_whole_mailing(): void
    {
        $mailing = $this->draftFor('a@example.com', 'b@example.com', 'c@example.com');

        $this->assertSame(3, app(MailingSender::class)->start($mailing));

        $this->assertSame('sync', config('queue.default'));
        $this->assertSame(['mailings'], DB::table('jobs')->pluck('queue')->all());
        $this->assertSame([], $this->sentTo());

        $this->work();

        $this->assertSame(['a@example.com', 'b@example.com', 'c@example.com'], $this->sentTo());
        $mailing->refresh();
        $this->assertSame(MailingStatus::Sent, $mailing->status);
        $this->assertNotNull($mailing->started_at);
        $this->assertNotNull($mailing->finished_at);
        $this->assertSame(['pending' => 0, 'sent' => 3, 'failed' => 0, 'skipped' => 0, 'total' => 3], $mailing->recipientCounts());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_only_a_draft_can_be_started_and_only_once(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'b@example.com');
        $staleCopy = Mailing::find($mailing->id);

        $this->assertSame(2, app(MailingSender::class)->start($mailing));
        $this->assertSame(0, app(MailingSender::class)->start($mailing));
        $this->assertSame(0, app(MailingSender::class)->start($staleCopy));

        $this->assertSame(2, MailingRecipient::count());
        Queue::assertPushed(SendMailing::class, 1);
        Queue::assertPushed(SendMailing::class, fn (SendMailing $job) => $job->connection === 'database' && $job->queue === 'mailings');
    }

    public function test_a_mailing_without_recipients_stays_a_draft(): void
    {
        Queue::fake();
        $mailing = Mailing::factory()->create();

        $this->assertSame(0, app(MailingSender::class)->start($mailing));

        $this->assertSame(MailingStatus::Draft, $mailing->status);
        Queue::assertNothingPushed();
    }

    public function test_the_recipients_are_fixed_at_the_start(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com');
        app(MailingSender::class)->start($mailing);

        $this->signup($this->previous, 'later@example.com');
        $this->send($mailing);

        $this->assertSame(['a@example.com'], $this->sentTo());
    }

    public function test_only_one_of_two_workers_can_claim_a_mail(): void
    {
        $recipient = MailingRecipient::factory()->create();
        $sameRow = MailingRecipient::find($recipient->id);

        $this->assertTrue($recipient->claim());
        $this->assertFalse($sameRow->claim());
        $this->assertFalse($recipient->claim());
    }

    public function test_a_second_worker_during_sending_does_not_send_anything_twice(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'b@example.com', 'c@example.com');
        app(MailingSender::class)->start($mailing);
        $second = false;

        Event::listen(MessageSending::class, function () use ($mailing, &$second): void {
            if (! $second) {
                $second = true;
                $this->send($mailing);
            }
        });

        $this->send($mailing);

        $this->assertTrue($second);
        $this->assertEqualsCanonicalizing(['a@example.com', 'b@example.com', 'c@example.com'], $this->sentTo());
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);
    }

    public function test_a_mail_claimed_by_a_crashed_worker_fails_instead_of_being_sent_again(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'b@example.com');
        app(MailingSender::class)->start($mailing);
        // The worker died between claiming and sending.
        $mailing->recipients()->where('email', 'a@example.com')->sole()->claim();

        $this->send($mailing);

        $this->assertSame(['b@example.com'], $this->sentTo());
        $this->assertSame(MailingStatus::Sending, $mailing->fresh()->status);
        Queue::assertPushed(SendMailing::class, fn (SendMailing $job) => $job->delay === 60);

        $this->travel(11)->minutes();
        $this->send($mailing);

        $this->assertSame(['b@example.com'], $this->sentTo());
        $stuck = $mailing->recipients()->where('email', 'a@example.com')->sole();
        $this->assertSame(MailingRecipientStatus::Failed, $stuck->status);
        $this->assertStringContainsString('mogelijk wel aangekomen', $stuck->error);
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);

        $this->assertSame(1, app(MailingSender::class)->retryFailed($mailing));
        $this->assertSame(MailingStatus::Sending, $mailing->status);
        $this->assertNull($mailing->finished_at);
        $this->send($mailing);

        $this->assertSame(['b@example.com', 'a@example.com'], $this->sentTo());
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);
    }

    public function test_pausing_halfway_stops_before_the_next_mail_and_resuming_sends_the_rest_once(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'b@example.com', 'c@example.com');
        app(MailingSender::class)->start($mailing);
        $pause = true;

        Event::listen(MessageSending::class, function () use ($mailing, &$pause): void {
            if ($pause) {
                app(MailingSender::class)->pause(Mailing::find($mailing->id));
            }
        });

        $this->send($mailing);

        $this->assertSame(['a@example.com'], $this->sentTo());
        $this->assertSame(MailingStatus::Paused, $mailing->fresh()->status);
        $this->assertSame(2, $mailing->recipients()->where('status', 'pending')->whereNull('claimed_at')->count());

        // A job that was still waiting does nothing while paused.
        $this->send($mailing);
        $this->assertCount(1, $this->sentTo());

        $pause = false;
        $this->assertFalse(app(MailingSender::class)->pause($mailing));
        $this->assertTrue(app(MailingSender::class)->resume($mailing));
        $this->assertFalse(app(MailingSender::class)->resume($mailing));
        $this->send($mailing);

        $this->assertSame(['a@example.com', 'b@example.com', 'c@example.com'], $this->sentTo());
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);
        Queue::assertPushed(SendMailing::class, 2);
    }

    public function test_one_failing_address_does_not_stop_the_others(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'bad@example.com', 'c@example.com');
        app(MailingSender::class)->start($mailing);
        $broken = true;

        Event::listen(MessageSending::class, function (MessageSending $sending) use (&$broken): void {
            if ($broken && $sending->message->getTo()[0]->getAddress() === 'bad@example.com') {
                throw new RuntimeException('550 bad@example.com rejected, password hunter2', 550);
            }
        });

        $this->send($mailing);

        $this->assertSame(['a@example.com', 'c@example.com'], $this->sentTo());
        $failed = $mailing->recipients()->where('status', 'failed')->sole();
        $this->assertSame('Verzenden mislukt: RuntimeException (code 550)', $failed->error);
        $this->assertNull($failed->sent_at);
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);

        $broken = false;
        $this->assertSame(1, app(MailingSender::class)->retryFailed($mailing));
        $this->send($mailing);

        $this->assertSame(['a@example.com', 'c@example.com', 'bad@example.com'], $this->sentTo());
        $this->assertNull($failed->fresh()->error);
    }

    public function test_retrying_a_paused_mailing_keeps_it_paused(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'b@example.com');
        app(MailingSender::class)->start($mailing);
        app(MailingSender::class)->pause($mailing);
        $mailing->recipients()->first()->markFailed('test');

        $this->assertSame(1, app(MailingSender::class)->retryFailed($mailing));

        $this->assertSame(MailingStatus::Paused, $mailing->status);
        Queue::assertPushed(SendMailing::class, 1);
    }

    public function test_a_draft_cannot_be_paused_resumed_or_retried(): void
    {
        $mailing = Mailing::factory()->create();

        $this->assertFalse(app(MailingSender::class)->pause($mailing));
        $this->assertFalse(app(MailingSender::class)->resume($mailing));
        $this->assertSame(0, app(MailingSender::class)->retryFailed($mailing));
        $this->assertSame(MailingStatus::Draft, $mailing->status);
    }

    public function test_an_opt_out_after_the_start_is_respected(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com', 'b@example.com');
        app(MailingSender::class)->start($mailing);

        MailOptOut::add('A@example.com');
        $this->send($mailing);

        $this->assertSame(['b@example.com'], $this->sentTo());
        $this->assertSame(MailingRecipientStatus::Skipped, $mailing->recipients()->where('email', 'a@example.com')->sole()->status);
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);
    }

    public function test_the_rate_limit_spreads_the_mails_over_the_minutes(): void
    {
        config(['mail.mailings.per_minute' => 2]);
        Queue::fake();
        $this->freezeSecond();
        $mailing = $this->draftFor('a@example.com', 'b@example.com', 'c@example.com', 'd@example.com', 'e@example.com');
        app(MailingSender::class)->start($mailing);

        $this->send($mailing);
        $this->send($mailing);

        $this->assertCount(2, $this->sentTo());
        Queue::assertPushed(SendMailing::class, fn (SendMailing $job) => $job->delay > 0 && $job->delay <= 55);

        // The next run of the scheduler, a minute later.
        $this->travel(60)->seconds();
        $this->send($mailing);
        $this->assertCount(4, $this->sentTo());

        $this->travel(60)->seconds();
        $this->send($mailing);
        $this->assertCount(5, $this->sentTo());
        $this->assertSame(MailingStatus::Sent, $mailing->fresh()->status);
    }

    /** SQL Server accepts 2100 parameters per statement. */
    public function test_more_recipients_than_fit_in_one_statement(): void
    {
        Queue::fake();

        foreach (array_chunk(range(1, 2200), 150) as $numbers) {
            Signup::query()->insert(array_map(fn (int $number) => [
                'event_id' => $this->previous->id,
                'first_name' => 'Gamer',
                'last_name' => 'Test',
                'student_number' => (string) $number,
                'email' => "gamer{$number}@example.com",
            ], $numbers));
        }

        $mailing = Mailing::factory()->create();

        $this->assertSame(2200, app(Audience::class)->count($mailing));
        $this->assertSame(2200, app(MailingSender::class)->start($mailing));
        $this->assertSame(2200, $mailing->recipients()->count());

        $mailing->recipients()->update(['status' => 'failed']);
        $this->assertSame(2200, app(MailingSender::class)->retryFailed($mailing));
    }

    public function test_deleting_the_edition_keeps_the_mailing_without_an_audience(): void
    {
        $empty = $this->previous->replicate();
        $empty->save();
        $mailing = Mailing::factory()->forEdition($empty)->create();
        $this->signup($this->current, 'a@example.com');

        $empty->delete();

        $this->assertNull($mailing->fresh()->event_id);
        $this->assertSame(0, app(Audience::class)->count($mailing->fresh()));
    }

    public function test_a_duplicate_is_a_new_draft(): void
    {
        Queue::fake();
        $mailing = $this->draftFor('a@example.com');
        $mailing->update(['button_label' => 'Inschrijven', 'button_url' => 'https://nachtvancuijk.nl']);
        app(MailingSender::class)->start($mailing);

        $copy = $mailing->duplicate();

        $this->assertSame(MailingStatus::Draft, $copy->status);
        $this->assertEquals($mailing->only(['subject', 'body', 'button_label', 'button_url', 'audience']), $copy->only(['subject', 'body', 'button_label', 'button_url', 'audience']));
        $this->assertNull($copy->started_at);
        $this->assertSame(0, $copy->recipients()->count());
    }

    private function send(Mailing $mailing): void
    {
        app()->call([new SendMailing($mailing->id), 'handle']);
    }

    /** What the scheduler runs every minute. */
    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'mailings', '--stop-when-empty' => true])
            ->assertSuccessful()
            ->run();
    }
}
