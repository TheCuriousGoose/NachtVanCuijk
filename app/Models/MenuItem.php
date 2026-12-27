<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One link of the menu on top or of a footer column. Read and written through App\Services\Settings\SiteMenu. */
#[Fillable(['menu', 'menu_column_id', 'label', 'link', 'position', 'is_visible'])]
class MenuItem extends Model
{
    public const HEADER = 'header';

    public const FOOTER = 'footer';

    protected $attributes = ['is_visible' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['menu_column_id' => 'integer', 'position' => 'integer', 'is_visible' => 'boolean'];
    }
}
