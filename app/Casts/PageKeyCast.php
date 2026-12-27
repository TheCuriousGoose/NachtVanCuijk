<?php

namespace App\Casts;

use App\Enums\BlockPage;
use App\Support\Content\SitePage;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<BlockPage|string, SitePage|string>
 */
class PageKeyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): BlockPage|string|null
    {
        return $value === null ? null : (BlockPage::tryFrom($value) ?? $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof SitePage ? $value->key() : $value;
    }
}
