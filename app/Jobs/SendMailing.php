<?php

namespace App\Jobs;

use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use App\Mail\MailingMail;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use App\Services\Mail\MailingSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Sends the next mails of one mailing, as many as the rate limit and the time allow, and queues
 * itself again while mails are waiting. Always on the database queue, whatever the default is.
 */
class SendMailing implements ShouldQueue
{
    use Queueable;

    public const RATE_LIMITER = 'mailings';

    /**
     * A little under a minute: the scheduler starts a worker every minute, and a full window
     * of 60 seconds would still be closed when the next one looks.
     */
    private const RATE_WINDOW = 55;

    /** Seconds of sending per job, well within the retry_after of the queue. */
    private const TIME_BUDGET = 40;

    /** Retrying is safe because every mail is claimed first, so a database hiccup must not end the chain. */
    public int $tries = 0;

    public int $timeout = 80;

    public int $backoff = 60;

    public function __construct(public int $mailingId)
    {
        $this->onConnection('database')->onQueue('mailings');
    }

    public function handle(MailingSender $sender): void
    {
        $mailing = Mailing::query()->find($this->mailingId);

        if ($mailing?->status !== MailingStatus::Sending) {
            return;
        }

        $sender->failStaleClaims($mailing);

        $perMinute = max(1, (int) config('mail.mailings.per_minute', 30));
        $deadline = now()->getTimestamp() + self::TIME_BUDGET;
        $waiting = $mailing->recipients()->where('status', MailingRecipientStatus::Pending)->whereNull('claimed_at');

        foreach ($waiting->lazyById(100) as $recipient) {
            if (RateLimiter::tooManyAttempts(self::RATE_LIMITER, $perMinute) || now()->getTimestamp() >= $deadline) {
                break;
            }

            if ($recipient->claim() && ! $this->deliver($mailing, $recipient)) {
                return;
            }
        }

        $this->continueOrFinish($sender, $mailing, $perMinute);
    }

    /** @return bool false when the mailing was paused and nothing more may be sent */
    private function deliver(Mailing $mailing, MailingRecipient $recipient): bool
    {
        // Both can have changed since the job started, so look right before sending.
        $mailing->refresh();

        if ($mailing->status !== MailingStatus::Sending) {
            $recipient->releaseClaim();

            return false;
        }

        if (MailOptOut::covers($recipient->email)) {
            $recipient->markSkipped('Uitgeschreven.');

            return true;
        }

        RateLimiter::hit(self::RATE_LIMITER, self::RATE_WINDOW);

        try {
            Mail::to([['email' => $recipient->email, 'name' => $recipient->first_name]])
                ->send(new MailingMail($mailing, $recipient));
        } catch (Throwable $exception) {
            // Mail server messages can quote addresses and settings, so only the type is kept.
            $reason = class_basename($exception).' (code '.$exception->getCode().')';
            Log::warning('Mailing mail failed.', ['mailing_id' => $mailing->id, 'recipient_id' => $recipient->id, 'exception' => $reason]);
            $recipient->markFailed('Verzenden mislukt: '.$reason);

            return true;
        }

        $recipient->markSent();

        return true;
    }

    private function continueOrFinish(MailingSender $sender, Mailing $mailing, int $perMinute): void
    {
        $pending = $mailing->recipients()->where('status', MailingRecipientStatus::Pending);

        if (! $pending->clone()->exists()) {
            $sender->finishWhenDone($mailing);

            return;
        }

        // Only claimed mails left: another worker has them, or died. Look again later.
        $delay = 60;

        if ($pending->whereNull('claimed_at')->exists()) {
            $delay = RateLimiter::tooManyAttempts(self::RATE_LIMITER, $perMinute) ? RateLimiter::availableIn(self::RATE_LIMITER) : 0;
        }

        self::dispatch($mailing->id)->delay($delay);
    }
}
