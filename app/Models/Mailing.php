<?php

namespace App\Models;

use App\Enums\MailingAudience;
use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use App\Jobs\SendMailing;
use App\Services\Editions\CurrentEdition;
use Carbon\CarbonInterface;
use Database\Factories\MailingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A mail to many people. The status only changes through start(), pause(), resume() and retryFailed().
 * The subject and the Markdown body may contain {voornaam}, {editie}, {datum} and {tijd}.
 */
#[Fillable(['subject', 'body', 'button_label', 'button_url', 'audience', 'event_id', 'exclude_current', 'created_by'])]
class Mailing extends Model
{
    /** @use HasFactory<MailingFactory> */
    use HasFactory;

    private const HEARTBEAT = 'mail.scheduler.heartbeat';

    /** A claim this old belongs to a worker that died. Far longer than sending one mail can take. */
    private const STALE_CLAIM_MINUTES = 10;

    protected $attributes = [
        'status' => 'draft',
        'exclude_current' => true,
    ];

    /** @return HasMany<MailingRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(MailingRecipient::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === MailingStatus::Draft;
    }

    /**
     * One row per lower-cased address: "email" and the "first_name" of its latest signup. The database
     * cannot judge whether an address is valid, so use audienceCount() for numbers shown to people.
     *
     * @return Builder<Signup>
     */
    public function audienceQuery(): Builder
    {
        $current = app(CurrentEdition::class)->active();
        $candidates = Signup::query();

        match ($this->audience) {
            MailingAudience::Previous => $candidates->when($current, fn (Builder $query) => $query->where('event_id', '!=', $current->id)),
            MailingAudience::Consented => $candidates->where('wants_updates', true),
            // A missing event_id matches nothing.
            MailingAudience::Edition => $candidates->where('event_id', $this->event_id),
        };

        $isCurrentEdition = $this->audience === MailingAudience::Edition && $this->event_id === $current?->id;

        if ($this->exclude_current && $current !== null && ! $isCurrentEdition) {
            $candidates->whereNotIn(DB::raw('lower(email)'), Signup::query()->where('event_id', $current->id)->selectRaw('lower(email)'));
        }

        $latest = $candidates
            ->whereNotIn(DB::raw('lower(email)'), MailOptOut::query()->select('email'))
            ->selectRaw('max(id)')
            ->groupByRaw('lower(email)');

        return Signup::query()
            ->select(['id', 'first_name'])
            ->selectRaw('lower(email) as email')
            ->whereIn('id', $latest)
            ->orderBy('id');
    }

    /** The number of mails start() would send right now. */
    public function audienceCount(): int
    {
        return $this->audienceRecipients()->count();
    }

    /**
     * The audience with invalid addresses left out.
     *
     * @return Collection<int, array{email: string, first_name: string}>
     */
    public function audienceRecipients(): Collection
    {
        return $this->audienceQuery()->toBase()->get()
            ->map(fn (object $row) => [
                'email' => mb_strtolower(trim((string) $row->email)),
                'first_name' => mb_substr(trim((string) $row->first_name), 0, 255),
            ])
            ->filter(fn (array $row) => filter_var($row['email'], FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false)
            // Spaces around an address can still make two database groups for one mailbox.
            ->keyBy('email')
            ->values();
    }

    /**
     * Fixes the recipients and starts sending. Only a draft can be started.
     *
     * @return int the number of recipients; 0 when nothing happened (not a draft, or nobody to send to)
     */
    public function start(): int
    {
        $count = DB::transaction(function (): int {
            $mailing = static::query()->lockForUpdate()->find($this->getKey());

            if (! $mailing?->isDraft()) {
                return 0;
            }

            $now = $mailing->freshTimestamp();
            $rows = $mailing->audienceRecipients()->map(fn (array $row) => $row + [
                'mailing_id' => $mailing->getKey(),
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

            $mailing->forceFill(['status' => MailingStatus::Sending, 'started_at' => $now])->save();
            SendMailing::dispatch($mailing->getKey());

            return $rows->count();
        });

        $this->refresh();

        return $count;
    }

    /** @return bool false when the mailing was not being sent */
    public function pause(): bool
    {
        return $this->changeStatus(MailingStatus::Sending, MailingStatus::Paused);
    }

    /** @return bool false when the mailing was not paused */
    public function resume(): bool
    {
        return DB::transaction(function (): bool {
            if (! $this->changeStatus(MailingStatus::Paused, MailingStatus::Sending)) {
                return false;
            }

            SendMailing::dispatch($this->getKey());

            return true;
        });
    }

    /**
     * Puts failed mails back in the queue. A paused mailing stays paused.
     *
     * @return int the number of mails that will be tried again
     */
    public function retryFailed(): int
    {
        $count = DB::transaction(function (): int {
            $mailing = static::query()->lockForUpdate()->find($this->getKey());

            if ($mailing === null || $mailing->isDraft()) {
                return 0;
            }

            $count = $mailing->recipients()->where('status', MailingRecipientStatus::Failed)->update([
                'status' => MailingRecipientStatus::Pending,
                'claimed_at' => null,
                'error' => null,
            ]);

            if ($count > 0 && $mailing->status !== MailingStatus::Paused) {
                $mailing->forceFill(['status' => MailingStatus::Sending, 'finished_at' => null])->save();
                SendMailing::dispatch($mailing->getKey());
            }

            return $count;
        });

        $this->refresh();

        return $count;
    }

    /**
     * A claimed mail whose worker died may or may not have left. It is not sent again by itself:
     * it shows as failed, and only retryFailed() sends it.
     */
    public function failStaleClaims(): void
    {
        $this->recipients()
            ->where('status', MailingRecipientStatus::Pending)
            ->where('claimed_at', '<', now()->subMinutes(self::STALE_CLAIM_MINUTES))
            ->update([
                'status' => MailingRecipientStatus::Failed,
                'error' => 'Onderbroken tijdens het verzenden; mogelijk wel aangekomen.',
            ]);
    }

    /** Marks the mailing as sent once nothing is waiting any more. */
    public function finishWhenDone(): void
    {
        static::query()
            ->whereKey($this->getKey())
            ->where('status', MailingStatus::Sending)
            ->whereDoesntHave('recipients', fn (Builder $query) => $query->where('status', MailingRecipientStatus::Pending))
            ->update(['status' => MailingStatus::Sent, 'finished_at' => now()]);

        $this->refresh();
    }

    /**
     * Progress per recipient status.
     *
     * @return array{pending: int, sent: int, failed: int, skipped: int, total: int}
     */
    public function recipientCounts(): array
    {
        $counts = $this->recipients()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $result = [];

        foreach (MailingRecipientStatus::cases() as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result + ['total' => array_sum($result)];
    }

    /** A new draft with the same content and audience. */
    public function duplicate(?User $by = null): self
    {
        $copy = new self($this->only(['subject', 'body', 'button_label', 'button_url', 'audience', 'event_id', 'exclude_current']));
        $copy->created_by = $by?->getKey();
        $copy->save();

        return $copy;
    }

    /** Called every minute by the scheduler. */
    public static function recordSchedulerHeartbeat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->getTimestamp());
    }

    public static function lastSchedulerRun(): ?CarbonInterface
    {
        $timestamp = Cache::get(self::HEARTBEAT);

        return $timestamp === null ? null : Date::createFromTimestamp($timestamp, config('app.timezone'));
    }

    /** Whether the scheduler ran in the last five minutes. Without it no mailing is sent. */
    public static function schedulerRanRecently(): bool
    {
        return static::lastSchedulerRun()?->greaterThanOrEqualTo(now()->subMinutes(5)) ?? false;
    }

    private function changeStatus(MailingStatus $from, MailingStatus $to): bool
    {
        $changed = static::query()->whereKey($this->getKey())->where('status', $from)->update(['status' => $to]) === 1;

        $this->refresh();

        return $changed;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'audience' => MailingAudience::class,
            'status' => MailingStatus::class,
            'event_id' => 'integer',
            'created_by' => 'integer',
            'exclude_current' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
