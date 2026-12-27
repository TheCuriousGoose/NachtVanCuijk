<?php

namespace App\Models;

use App\Enums\MailingRecipientStatus;
use Database\Factories\MailingRecipientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['mailing_id', 'email', 'first_name', 'status', 'claimed_at', 'error', 'sent_at'])]
class MailingRecipient extends Model
{
    /** @use HasFactory<MailingRecipientFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'pending',
    ];

    /** @return BelongsTo<Mailing, $this> */
    public function mailing(): BelongsTo
    {
        return $this->belongsTo(Mailing::class);
    }

    /**
     * Reserves this mail for the caller. One UPDATE with the conditions in it, so of two
     * workers only one gets true.
     */
    public function claim(): bool
    {
        $now = $this->freshTimestamp();

        $claimed = static::query()
            ->whereKey($this->getKey())
            ->where('status', MailingRecipientStatus::Pending)
            ->whereNull('claimed_at')
            ->update(['claimed_at' => $now]) === 1;

        if ($claimed) {
            $this->claimed_at = $now;
            $this->syncOriginalAttribute('claimed_at');
        }

        return $claimed;
    }

    /** Gives a claim back without having sent anything. */
    public function releaseClaim(): void
    {
        $this->forceFill(['claimed_at' => null])->save();
    }

    public function markSent(): void
    {
        $this->forceFill(['status' => MailingRecipientStatus::Sent, 'sent_at' => now(), 'error' => null])->save();
    }

    public function markFailed(string $error): void
    {
        $this->forceFill(['status' => MailingRecipientStatus::Failed, 'error' => mb_substr($error, 0, 255)])->save();
    }

    public function markSkipped(string $reason): void
    {
        $this->forceFill(['status' => MailingRecipientStatus::Skipped, 'error' => mb_substr($reason, 0, 255)])->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mailing_id' => 'integer',
            'status' => MailingRecipientStatus::class,
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
