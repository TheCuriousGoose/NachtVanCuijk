<?php

namespace App\Models;

use App\Enums\MailingAudience;
use App\Enums\MailingRecipientStatus;
use App\Enums\MailingStatus;
use Database\Factories\MailingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A mail to many people. The status only changes through App\Services\Mail\MailingSender.
 * The subject and the Markdown body may contain {voornaam}, {editie}, {datum} and {tijd}.
 */
#[Fillable(['subject', 'body', 'button_label', 'button_url', 'audience', 'event_id', 'exclude_current', 'created_by'])]
class Mailing extends Model
{
    /** @use HasFactory<MailingFactory> */
    use HasFactory;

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
