<?php

namespace App\Models;

use App\Casts\PageKeyCast;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Models\Concerns\FlushesPublicContent;
use App\Support\Content\SitePage;
use App\Support\Images\PageImage;
use Database\Factories\EventBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'event_id', 'page', 'type', 'position', 'is_visible', 'title', 'body',
    'button_label', 'button_url', 'image_path', 'image_alt', 'image_focus',
])]
class EventBlock extends Model
{
    use FlushesPublicContent;

    /** @use HasFactory<EventBlockFactory> */
    use HasFactory;

    protected $attributes = [
        'is_visible' => true,
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<EventBlockItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(EventBlockItem::class)->orderBy('position')->orderBy('id');
    }

    public function image(): ?PageImage
    {
        return PageImage::for($this->image_path, $this->image_alt, $this->image_focus);
    }

    /** @return list<string> */
    public function imagePaths(): array
    {
        return array_values(array_filter([$this->image_path, ...$this->items->pluck('image_path')->all()]));
    }

    /** @param Builder<EventBlock> $query */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    /** @param Builder<EventBlock> $query */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** @param Builder<EventBlock> $query */
    #[Scope]
    protected function forPage(Builder $query, SitePage $page): void
    {
        $query->where('page', $page->key());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_id' => 'integer',
            'page' => PageKeyCast::class,
            'type' => BlockType::class,
            'position' => 'integer',
            'is_visible' => 'boolean',
            'image_focus' => ImageFocus::class,
        ];
    }
}
