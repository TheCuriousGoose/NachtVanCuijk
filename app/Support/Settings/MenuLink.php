<?php

namespace App\Support\Settings;

use App\Enums\BlockPage;
use App\Rules\SafeLink;
use App\Support\Content\EditionText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Where a link of the menu or footer goes. It is stored as "page:<name>" for a page of the site,
 * as a placeholder such as {discord} for a link from the settings, or as an own path or https
 * address that was typed.
 */
final readonly class MenuLink
{
    /** The links from the settings that can be chosen. */
    public const array FROM_SETTINGS = ['{instagram}' => 'Instagram', '{discord}' => 'Discord', '{facebook}' => 'Facebook', 'mailto:{email}' => 'E-mail'];

    private function __construct(
        public string $url,
        public bool $external,
        private ?BlockPage $page = null,
    ) {}

    /** Null when the link leads nowhere: the site leaves it out then, and the panel says why. */
    public static function resolve(string $link): ?self
    {
        if (str_starts_with($link, 'page:')) {
            $page = BlockPage::fromLink(substr($link, 5));

            return $page !== null && Route::has($page->route()) ? new self(route($page->route()), false, $page) : null;
        }

        if (in_array($link, EditionText::LINKS, true)) {
            $url = EditionText::link($link);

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
        if ($this->page !== null) {
            return request()->routeIs($this->page->activeRoutes());
        }

        return ! $this->external && rtrim($this->url, '/') === rtrim(request()->url(), '/');
    }

    public function isHome(): bool
    {
        return $this->page === BlockPage::Home;
    }

    public function isTerms(): bool
    {
        return $this->page === BlockPage::Terms;
    }

    /** Why a stored link is left out, in words for the panel; null when it works. */
    public static function problem(string $link): ?string
    {
        if (self::resolve($link) !== null) {
            return null;
        }

        return in_array($link, EditionText::LINKS, true)
            ? 'Niet ingevuld bij Instellingen'
            : 'Deze pagina bestaat niet';
    }

    /** What the stored link is called in the panel. */
    public static function describe(string $link): string
    {
        if (str_starts_with($link, 'page:')) {
            return BlockPage::fromLink(substr($link, 5))?->label() ?? substr($link, 5);
        }

        return isset(self::FROM_SETTINGS[$link]) ? self::FROM_SETTINGS[$link].' (uit Instellingen)' : $link;
    }

    /** @return array<string, string> every link that can be picked from the list, without typing */
    public static function choices(): array
    {
        $pages = [];

        foreach (BlockPage::linkable() as $page) {
            $pages['page:'.$page->value] = $page->label();
        }

        return $pages + array_map(fn (string $name) => $name.' (uit Instellingen)', self::FROM_SETTINGS);
    }

    /** Whether a path on this site leads to a page or a file. */
    public static function pathExists(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $file = ltrim(rawurldecode($path), '/');

        if ($path === '' || str_contains($file, '..')) {
            return false;
        }

        if ($file !== '' && is_file(public_path($file))) {
            return true;
        }

        $request = Request::create($path);

        // matches() only looks; matching through the router would rebind the current route.
        foreach (Route::getRoutes()->get('GET') as $route) {
            if ($route->matches($request)) {
                return true;
            }
        }

        return false;
    }
}
