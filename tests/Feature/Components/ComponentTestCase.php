<?php

namespace Tests\Feature\Components;

use DOMDocument;
use DOMXPath;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

abstract class ComponentTestCase extends TestCase
{
    protected const ROUTES = [
        'home', 'about', 'signup.create', 'competitions.create', 'make-a-wish', 'contact', 'terms',
        'panel.home', 'panel.login', 'panel.logout', 'panel.check-in.index', 'panel.signups.index', 'panel.messages.index', 'panel.competitions.index',
        'panel.sponsors.index', 'panel.events.index', 'panel.events.activate', 'panel.pages.current', 'panel.menu.index', 'panel.games.index', 'panel.classrooms.index', 'panel.timeline.index',
        'panel.settings.index',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withViewErrors([]);

        // Stand-ins for pages that do not exist (yet); real routes win.
        foreach (self::ROUTES as $name) {
            if (! Route::has($name)) {
                Route::get('/_dummy/'.str_replace('.', '/', $name), fn () => '')->name($name);
            }
        }

        Route::getRoutes()->refreshNameLookups();
        request()->setLaravelSession(app('session.store'));
    }

    protected function onRoute(string $name): void
    {
        $route = (new RoutingRoute(['GET'], '/_current', fn () => ''))->name($name);

        request()->setRouteResolver(fn () => $route);
    }

    protected function withOld(array $input): void
    {
        session()->flashInput($input);
    }

    protected function render(string $template, array $data = []): string
    {
        return (string) $this->blade($template, $data);
    }

    protected function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    protected function assertXpathCount(int $expected, string $query, string $html): void
    {
        $this->assertSame($expected, $this->xpath($html)->query($query)->length, "Query {$query} in:\n{$html}");
    }

    /** @return list<string> */
    protected function texts(string $query, string $html): array
    {
        return array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($this->xpath($html)->query($query), false),
        );
    }
}
