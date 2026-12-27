<?php

namespace App\Models;

use App\Enums\BlockIcon;
use App\Enums\ImageFocus;
use App\Models\Concerns\FlushesPublicContent;
use App\Support\Images\PageImage;
use Database\Factories\EventBlockItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_block_id', 'position', 'title', 'body', 'icon', 'image_path', 'image_alt', 'image_focus', 'link_label', 'link_url',
])]
class EventBlockItem extends Model
{
    use FlushesPublicContent;

    /** @use HasFactory<EventBlockItemFactory> */
    use HasFactory;

    /** @return BelongsTo<EventBlock, $this> */
    public function block(): BelongsTo
    {
        return $this->belongsTo(EventBlock::class, 'event_block_id');
    }

    public function image(): ?PageImage
    {
        return PageImage::for($this->image_path, $this->image_alt, $this->image_focus);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_block_id' => 'integer',
            'position' => 'integer',
            'icon' => BlockIcon::class,
            'image_focus' => ImageFocus::class,
        ];
    }
}
