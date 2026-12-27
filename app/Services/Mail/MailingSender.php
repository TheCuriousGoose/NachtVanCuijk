<?php

namespace App\Services\Mail;

use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use App\Jobs\SendMailing;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Services\Signups\SignupService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MailingSender
{
    private const STALE_CLAIM_MINUTES = 10;

    public function __construct(private readonly MailingAudienceQuery $audience) {}

    /**
     * The row is locked, so a change cannot cross the start of the mailing.
     *
     * @param  Closure(Mailing): mixed  $change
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

    public function pause(Mailing $mailing): bool
    {
        return $this->changeStatus($mailing, MailingStatus::Sending, MailingStatus::Paused);
    }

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

    public function retryFailed(Mailing $mailing): int
    {
        $count = DB::transaction(function () use ($mailing): int {
            $started = Mailing::query()->lockForUpdate()->find($mailing->getKey());

            if ($started === null || $started->isDraft()) {
                return 0;
            }

            $failed = $started->recipients()
                ->where('status', MailingRecipientStatus::Failed)
                ->where('email', 'not like', '%'.SignupService::ANONYMOUS_DOMAIN);

            $count = $failed->update([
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

    /** A claimed mail of a dead worker may have left, so it is not resent by itself. */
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
