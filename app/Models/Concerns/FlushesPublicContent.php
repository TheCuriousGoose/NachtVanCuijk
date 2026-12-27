<?php

namespace App\Models\Concerns;

use App\Services\Cache\PublicContentCache;

/** Query builder writes and pivot changes fire no model events: flush by hand there. */
trait FlushesPublicContent
{
    protected static function bootFlushesPublicContent(): void
    {
        $flush = static fn () => app(PublicContentCache::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }
}
