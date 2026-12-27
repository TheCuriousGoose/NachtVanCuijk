<?php

namespace App\Services\Mail;

use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use App\Jobs\SendMailing;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The only place where the status of a mailing changes. */
class MailingSender
{
    /** A claim this old belongs to a worker that died. Far longer than sending one mail can take. */
    private const STALE_CLAIM_MINUTES = 10;

    public function __construct(private readonly Audience $audience) {}

    /**
     * Runs a change to a draft with the row locked, so that it cannot cross a start of the mailing.
     *
     * @param  Closure(Mailing): mixed  $change
     * @return bool false when the mailing is no longer a draft
     */
    public function whileDraft(Mailing $mailing, Closure $change): bool
    {
        return DB::transaction(function () use ($mailing, $change): bool {
            $current = Mailing::query()->lockForUpdate()->find($mailing->getKey());

            if (! $current?->isDraft()) {
                return false;
            }

            $change($current);

            return true;
        });
    }

    /**
     * Fixes the recipients and starts sending. Only a draft can be started.
     *
     * @return int the number of recipients; 0 when nothing happened (not a draft, or nobody to send to)
     */
    public function start(Mailing $mailing): int
    {
        $count = DB::transaction(function () use ($mailing): int {
            $draft = Mailing::query()->lockForUpdate()->find($mailing->getKey());

            if (! $draft?->isDraft()) {
                return 0;
            }

            $now = $draft->freshTimestamp();
            $rows = $this->audience->recipients($draft)->map(fn (array $row) => $row + [
                'mailing_id' => $draft->getKey(),
                'status' => MailingRecipientStatus::Pending->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($rows->isEmpty()) {
                return 0;
            }

            // Six values a row; SQL Server allows 2100 per statement.
            foreach ($rows->chunk(300) as $chunk) {
                MailingRecipient::query()->insert($chunk->values()->all());
            }

            $draft->forceFill(['status' => MailingStatus::Sending, 'started_at' => $now])->save();
            SendMailing::dispatch($draft->getKey());

            return $rows->count();
        });

        $mailing->refresh();

        return $count;
    }

    /** @return bool false when the mailing was not being sent */
    public function pause(Mailing $mailing): bool
    {
        return $this->changeStatus($mailing, MailingStatus::Sending, MailingStatus::Paused);
    }

    /** @return bool false when the mailing was not paused */
    public function resume(Mailing $mailing): bool
    {
        return DB::transaction(function () use ($mailing): bool {
            if (! $this->changeStatus($mailing, MailingStatus::Paused, MailingStatus::Sending)) {
                return false;
            }

            SendMailing::dispatch($mailing->getKey());

            return true;
        });
    }

    /**
     * Puts failed mails back in the queue. A paused mailing stays paused.
     *
     * @return int the number of mails that will be tried again
     */
    public function retryFailed(Mailing $mailing): int
    {
        $count = DB::transaction(function () use ($mailing): int {
            $started = Mailing::query()->lockForUpdate()->find($mailing->getKey());

            if ($started === null || $started->isDraft()) {
                return 0;
            }

            $count = $started->recipients()->where('status', MailingRecipientStatus::Failed)->update([
                'status' => MailingRecipientStatus::Pending,
                'claimed_at' => null,
                'error' => null,
            ]);

            if ($count > 0 && $started->status !== MailingStatus::Paused) {
                $started->forceFill(['status' => MailingStatus::Sending, 'finished_at' => null])->save();
                SendMailing::dispatch($started->getKey());
            }

            return $count;
        });

        $mailing->refresh();

        return $count;
    }

    /**
     * A claimed mail whose worker died may or may not have left. It is not sent again by itself:
     * it shows as failed, and only retryFailed() sends it.
     */
    public function failStaleClaims(Mailing $mailing): void
    {
        $mailing->recipients()
            ->where('status', MailingRecipientStatus::Pending)
            ->where('claimed_at', '<', now()->subMinutes(self::STALE_CLAIM_MINUTES))
            ->update([
                'status' => MailingRecipientStatus::Failed,
                'error' => 'Onderbroken tijdens het verzenden; mogelijk wel aangekomen.',
            ]);
    }

    /** Marks the mailing as sent once nothing is waiting any more. */
    public function finishWhenDone(Mailing $mailing): void
    {
        Mailing::query()
            ->whereKey($mailing->getKey())
            ->where('status', MailingStatus::Sending)
            ->whereDoesntHave('recipients', fn (Builder $query) => $query->where('status', MailingRecipientStatus::Pending))
            ->update(['status' => MailingStatus::Sent, 'finished_at' => now()]);

        $mailing->refresh();
    }

    private function changeStatus(Mailing $mailing, MailingStatus $from, MailingStatus $to): bool
    {
        $changed = Mailing::query()->whereKey($mailing->getKey())->where('status', $from)->update(['status' => $to]) === 1;

        $mailing->refresh();

        return $changed;
    }
}
