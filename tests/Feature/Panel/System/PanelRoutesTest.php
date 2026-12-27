<?php

namespace Tests\Feature\Panel\System;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Panel\PanelTestCase;

class PanelRoutesTest extends PanelTestCase
{
    private const RESOURCES = [
        'home', 'logout', 'signups', 'competitions', 'events', 'classrooms',
        'games', 'sponsors', 'timeline', 'settings', 'users', 'mailings', 'opt-outs', 'mail', 'pages', 'messages', 'menu',
    ];

    public function test_every_resource_has_a_protected_route(): void
    {
        $resources = array_map(
            fn (RoutingRoute $route) => explode('.', (string) $route->getName())[1] ?? '',
            $this->protectedRoutes(),
        );

        foreach (self::RESOURCES as $resource) {
            $this->assertContains($resource, $resources);
        }
    }

    public function test_every_panel_route_except_login_is_behind_auth(): void
    {
        foreach ($this->protectedRoutes() as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_guests_are_redirected_on_every_panel_route(): void
    {
        foreach ($this->protectedRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->call($method, $this->concreteUri($route))
                    ->assertRedirect(route('panel.login'));
            }
        }
    }

    public function test_guests_get_401_on_every_panel_route_for_json(): void
    {
        foreach ($this->protectedRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->json($method, $this->concreteUri($route))->assertUnauthorized();
            }
        }
    }

    /** @return list<RoutingRoute> */
    private function protectedRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (RoutingRoute $route) => ($route->uri() === 'panel' || str_starts_with($route->uri(), 'panel/'))
                && $route->uri() !== 'panel/login'
                && ! str_ends_with($route->uri(), '.php'),
        ));
    }

    private function concreteUri(RoutingRoute $route): string
    {
        return '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
    }
}
