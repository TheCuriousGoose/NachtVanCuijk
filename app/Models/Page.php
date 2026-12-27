<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Services\Content\PageService;
use App\Support\Content\SitePage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// No method may be called "title" or "slug": Eloquent would take it for a relation.
#[Fillable(['key', 'title', 'slug', 'restore_slug', 'description', 'trashed_at', 'updated_by'])]
class Page extends Model implements SitePage
{
    use FlushesPublicContent;

    protected static function booted(): void
    {
        $forget = fn () => app(PageService::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    public function key(): string
    {
        return (string) $this->getAttributeValue('key');
    }

    public function label(): string
    {
        return (string) $this->getAttributeValue('title');
    }

    public function path(): string
    {
        return '/'.$this->getAttributeValue('slug');
    }

    public function needsContent(): bool
    {
        return false;
    }

    public function isTrashed(): bool
    {
        return $this->trashed_at !== null;
    }

    /** @return HasMany<PageRedirect, $this> */
    public function redirects(): HasMany
    {
        return $this->hasMany(PageRedirect::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['trashed_at' => 'datetime', 'updated_by' => 'integer'];
    }
}
