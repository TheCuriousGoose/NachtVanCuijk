<?php

namespace App\Services\Cache;

use Closure;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Only the public pages read from it: the panel, the editor and every form post go to the database.
#[Scoped]
class PublicContentCache
{
    private const PREFIX = 'public-content';

    // A change made straight in the database shows up after this.
    private const MINUTES = 10;

    private bool $enabled = false;

    private ?string $version = null;

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }

    /**
     * @param  Closure(): array<mixed>  $read
     * @return array<mixed>
     */
    public function remember(string $key, Closure $read): array
    {
        // Taken before reading, so rows from before a change never land under the new version.
        $version = $this->enabled ? $this->version() : null;

        if ($version === null) {
            return $read();
        }

        $key = self::PREFIX.".{$version}.{$key}";
        // A broken store must not break a page.
        $kept = rescue(fn () => Cache::get($key));

        if (is_array($kept)) {
            return $kept;
        }

        $value = $read();
        rescue(fn () => Cache::put($key, $value, now()->addMinutes(self::MINUTES)));

        return $value;
    }

    /**
     * @param  Builder<covariant Model>|Relation<covariant Model, covariant Model, mixed>  $query
     * @return Collection<int, Model>
     */
    public function models(string $key, Builder|Relation $query): Collection
    {
        // Plain rows: the cache may not unserialize objects (cache.serializable_classes).
        return $query->getModel()->hydrate($this->remember($key, fn () => $query->get()->map->getAttributes()->all()));
    }

    public function flush(): void
    {
        DB::afterCommit(function (): void {
            $this->version = (string) Str::ulid();
            rescue(fn () => Cache::forever(self::PREFIX, $this->version));
        });
    }

    private function version(): ?string
    {
        return $this->version ??= rescue(fn () => Cache::rememberForever(self::PREFIX, fn () => (string) Str::ulid()));
    }
}
