<?php

namespace App\Models;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Support\Images\PageImage;
use Database\Factories\EventBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One block of a page of an edition. The visual editor changes it through
 * App\Services\Content\PageDrafts, which keeps the positions of a page 1, 2, 3 and so on.
 */
#[Fillable([
    'event_id', 'page', 'type', 'position', 'is_visible', 'title', 'body',
    'button_label', 'button_url', 'image_path', 'image_alt', 'image_focus',
])]
class EventBlock extends Model
{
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

    /** @return list<string> the photo files of the block and its items */
    public function imagePaths(): array
    {
        return array_values(array_filter([$this->image_path, ...$this->items->pluck('image_path')->all()]));
    }

    /** @param  Builder<EventBlock>  $query */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    /** @param  Builder<EventBlock>  $query */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** @param  Builder<EventBlock>  $query */
    #[Scope]
    protected function forPage(Builder $query, BlockPage $page): void
    {
        $query->where('page', $page->value);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_id' => 'integer',
            'page' => BlockPage::class,
            'type' => BlockType::class,
            'position' => 'integer',
            'is_visible' => 'boolean',
            'image_focus' => ImageFocus::class,
        ];
    }
}
