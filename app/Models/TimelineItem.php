<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Models\Concerns\HasUploadedImage;
use Database\Factories\TimelineItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'happened_on', 'description', 'image_path'])]
class TimelineItem extends Model
{
    use FlushesPublicContent;

    /** @use HasFactory<TimelineItemFactory> */
    use HasFactory;

    use HasUploadedImage;

    public function imageColumn(): string
    {
        return 'image_path';
    }

    public function imageFolder(): string
    {
        return 'timeline';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'happened_on' => 'date',
        ];
    }
}
