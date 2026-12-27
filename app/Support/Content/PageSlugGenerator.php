<?php

namespace App\Support\Content;

use App\Models\Page;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class PageSlugGenerator
{
    public const PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public const MAX = 80;

    /** @return list<string> */
    public static function reserved(): array
    {
        $reserved = ['build', 'index', 'storage'];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $first = explode('/', $route->uri())[0];

            if (! $route->isFallback && $first !== '' && ! str_contains($first, '{')) {
                $reserved[] = $first;
            }
        }

        foreach (scandir(public_path()) ?: [] as $file) {
            $reserved[] = $file;
        }

        return array_values(array_unique(array_map(mb_strtolower(...), $reserved)));
    }

    public static function problem(string $slug, ?Page $for = null): ?string
    {
        if (preg_match('/^'.self::PATTERN.'\z/', $slug) !== 1 || strlen($slug) > self::MAX) {
            return 'Een adres heeft alleen kleine letters, cijfers en streepjes, zoals huisregels of zaal-2.';
        }

        if (in_array($slug, self::reserved(), true)) {
            return 'Dit adres wordt al door de website gebruikt. Kies een ander.';
        }

        if (Page::query()->where('slug', $slug)->when($for?->exists, fn ($query) => $query->whereKeyNot($for->getKey()))->exists()) {
            return 'Een andere pagina heeft dit adres al.';
        }

        return null;
    }

    public static function from(string $title, ?Page $for = null): string
    {
        $base = rtrim(substr(Str::slug($title), 0, self::MAX - 4), '-') ?: 'pagina';
        $slug = $base;

        for ($number = 2; self::problem($slug, $for) !== null; $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }
}
