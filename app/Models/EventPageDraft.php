<?php

namespace App\Models;

use App\Enums\BlockPage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the visual editor has not published yet for one page of an edition. Changed only through
 * App\Services\Content\PageDrafts.
 *
 * content holds: "blocks" (null when there is no draft), "base" (fingerprint of the live blocks
 * the draft started from) and "uploads" (photo files uploaded in the editor of this page).
 */
#[Fillable(['event_id', 'page', 'content', 'revision', 'updated_by'])]
class EventPageDraft extends Model
{
    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return list<array<string, mixed>>|null the blocks of the draft, null when there is none */
    public function blocks(): ?array
    {
        return $this->content['blocks'] ?? null;
    }

    public function hasDraft(): bool
    {
        return $this->blocks() !== null;
    }

    /** @return list<string> */
    public function uploads(): array
    {
        return $this->content['uploads'] ?? [];
    }

    /** @return list<string> every photo this draft needs */
    public function images(): array
    {
        $images = $this->uploads();

        foreach ($this->blocks() ?? [] as $block) {
            $images[] = $block['image']['path'] ?? null;

            foreach ($block['items'] as $item) {
                $images[] = $item['image']['path'] ?? null;
            }
        }

        return array_values(array_unique(array_filter($images)));
    }

    /** Whether any draft needs this file, so that it must not be deleted. */
    public static function uses(string $path): bool
    {
        // The content is written with unescaped slashes, so a path stands in it as it is.
        return static::query()->where('content', 'like', "%{$path}%")->exists();
    }

    /** @return list<string> every photo of the drafts of an edition, to release after deleting it */
    public static function imagesOfEvent(Event $event): array
    {
        return static::query()->where('event_id', $event->getKey())->get()
            ->flatMap(fn (self $draft) => $draft->images())
            ->unique()->values()->all();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function content(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? [] : json_decode($value, true, 512, JSON_THROW_ON_ERROR),
            set: fn (array $value) => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_id' => 'integer',
            'page' => BlockPage::class,
            'revision' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
