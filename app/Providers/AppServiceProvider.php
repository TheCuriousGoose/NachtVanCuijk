<?php

namespace App\Providers;

use App\Models\ContactMessage;
use App\Services\Cache\PublicContentCache;
use App\Services\Events\CurrentEventService;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private const ID_PARAMETERS = [
        'classroom', 'contactMessage', 'event', 'game', 'mailing', 'menuColumn', 'menuItem', 'optOut',
        'recipient', 'signup', 'sponsor', 'timelineItem', 'user',
    ];

    public function register(): void
    {
        // Scoped, not singleton: a queue worker must read them again for every job.
        $this->app->scoped(SiteSettings::class);
        $this->app->scoped(SiteMenu::class);
        $this->app->scoped(CurrentEventService::class);

        // A stored hash that is not bcrypt must fail the login, not throw.
        config(['hashing.bcrypt.verify' => false]);
    }

    public function boot(): void
    {
        $this->useOwnAddress();

        // Migrations write around the models.
        $this->app['events']->listen(MigrationsEnded::class, fn () => $this->app->make(PublicContentCache::class)->flush());

        Route::patterns(array_fill_keys(self::ID_PARAMETERS, '[0-9]+'));

        // Generous: a whole school can share one IP address.
        $this->limitForm('signup', 120, 'signup.create');
        $this->limitForm('competitions', 120, 'competitions.create');
        // Lower: every message sends a mail.
        $this->limitForm('contact', 10, 'contact');

        // Per link, not per IP: mail providers send one-click requests from a few addresses.
        RateLimiter::for('unsubscribe', fn (Request $request) => Limit::perMinute(10)
            ->by($request->path().'|'.$request->query('signature')));

        View::composer([
            'components.blocks.signup-form',
            'components.layouts.public',
            'components.mail.*',
            'components.public.footer',
            'components.public.nav',
            'mail.*',
            'pages.unsubscribe',
            'panel.contact-messages.show',
        ], fn (ViewContract $view) => $view->with('site', app(SiteSettings::class)));
        View::composer(['components.public.footer', 'components.public.nav'], fn (ViewContract $view) => $view->with('menu', app(SiteMenu::class)));

        View::composer('components.panel.nav', fn (ViewContract $view) => $view->with([
            'unreadMessages' => rescue(fn () => ContactMessage::query()->unread()->count(), 0, report: false),
            'eventChoices' => rescue(fn () => app(CurrentEventService::class)->all(), collect(), report: false),
            'selectedEvent' => rescue(fn () => app(CurrentEventService::class)->forPanel(), report: false),
        ]));

        View::composer('components.public.footer', fn (ViewContract $view) => $view->with(
            'activeEvent',
            rescue(fn () => app(CurrentEventService::class)->active(), report: false),
        ));
    }

    // A forged Host header must not end up in a link, above all not in a mail.
    private function useOwnAddress(): void
    {
        $address = (string) config('app.url');

        if (! $this->app->isProduction() || parse_url($address, PHP_URL_HOST) === null) {
            return;
        }

        URL::forceRootUrl(rtrim($address, '/'));
        URL::forceScheme((string) parse_url($address, PHP_URL_SCHEME));
    }

    private function limitForm(string $name, int $perMinute, string $form): void
    {
        RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
            ->by($request->ip())
            ->response(fn () => to_route($form)
                ->withInput()
                ->with('error', 'Je hebt dit formulier te vaak verstuurd. Wacht even en probeer het opnieuw.')));
    }
}
