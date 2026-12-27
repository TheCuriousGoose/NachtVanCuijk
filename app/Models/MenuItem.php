<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['menu', 'menu_column_id', 'label', 'link', 'position', 'is_visible'])]
class MenuItem extends Model
{
    use FlushesPublicContent;

    public const HEADER = 'header';

    public const FOOTER = 'footer';

    protected $attributes = ['is_visible' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['menu_column_id' => 'integer', 'position' => 'integer', 'is_visible' => 'boolean'];
    }
}
