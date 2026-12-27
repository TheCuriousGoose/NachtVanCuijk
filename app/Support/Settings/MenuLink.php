<?php

namespace App\Support\Settings;

use App\Enums\StandardPage;
use App\Rules\SafeLink;
use App\Services\Content\PageService;
use App\Support\Content\EventPlaceholders;
use App\Support\Content\SitePage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final readonly class MenuLink
{
    public const array FROM_SETTINGS = ['{instagram}' => 'Instagram', '{discord}' => 'Discord', '{facebook}' => 'Facebook', 'mailto:{email}' => 'E-mail'];

    private function __construct(
        public string $url,
        public bool $external,
        private ?SitePage $page = null,
    ) {}

    public static function resolve(string $link): ?self
    {
        if (str_starts_with($link, 'page:')) {
            $page = self::page($link);

            return $page !== null && self::pages()->isOnWebsite($page) ? new self(url($page->path()), false, $page) : null;
        }

        if (in_array($link, EventPlaceholders::LINKS, true)) {
            $url = EventPlaceholders::link($link);

            return $url === null ? null : new self($url, str_starts_with($url, 'https://'));
        }

        if (! SafeLink::allows($link)) {
            return null;
        }

        if (str_starts_with($link, '/')) {
            return self::pathExists($link) ? new self(url($link), false) : null;
        }

        return new self($link, str_starts_with($link, 'https://'));
    }

    public function isCurrent(): bool
    {
        if ($this->page instanceof StandardPage) {
            return request()->routeIs($this->page->activeRoutes());
        }

        return ! $this->external && rtrim($this->url, '/') === rtrim(request()->url(), '/');
    }

    public function isHome(): bool
    {
        return $this->page === StandardPage::Home;
    }

    public function isTerms(): bool
    {
        return $this->page === StandardPage::Terms;
    }

    public static function problem(string $link): ?string
    {
        if (self::resolve($link) !== null) {
            return null;
        }

        if (in_array($link, EventPlaceholders::LINKS, true)) {
            return 'Niet ingevuld bij Instellingen';
        }

        $page = str_starts_with($link, 'page:') ? self::page($link) : self::pages()->findByPath((string) parse_url($link, PHP_URL_PATH));

        return $page === null ? 'Deze pagina bestaat niet' : 'Deze pagina staat niet op de website';
    }

    public static function describe(string $link): string
    {
        if (str_starts_with($link, 'page:')) {
            $page = self::page($link);

            return $page === null ? 'Verwijderde pagina' : self::pages()->label($page);
        }

        return isset(self::FROM_SETTINGS[$link]) ? self::FROM_SETTINGS[$link].' (uit Instellingen)' : $link;
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        $pages = [];

        foreach (self::pages()->linkable() as $page) {
            $pages['page:'.$page->key()] = self::pages()->label($page);
        }

        return $pages + array_map(fn (string $name) => $name.' (uit Instellingen)', self::FROM_SETTINGS);
    }

    public static function pathExists(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $file = ltrim(rawurldecode($path), '/');

        if ($path === '' || str_contains($file, '..')) {
            return false;
        }

        if (($page = self::pages()->findByPath($path)) !== null) {
            return self::pages()->isOnWebsite($page);
        }

        if ($file !== '' && is_file(public_path($file))) {
            return true;
        }

        $request = Request::create($path);

        // matches() only looks; matching through the router would rebind the current route.
        foreach (Route::getRoutes()->get('GET') as $route) {
            // The fallback route of custom pages matches any word.
            if (! $route->isFallback && $route->matches($request)) {
                return true;
            }
        }

        return false;
    }

    private static function page(string $link): ?SitePage
    {
        $key = substr($link, 5);

        return StandardPage::tryFrom($key) !== null ? StandardPage::fromLink($key) : self::pages()->find($key);
    }

    private static function pages(): PageService
    {
        return app(PageService::class);
    }
}
