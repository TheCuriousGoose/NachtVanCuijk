<?php

namespace App\Providers;

use App\Models\ContactMessage;
use App\Services\Editions\CurrentEdition;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: read once per request, and again for every queued job.
        $this->app->scoped(SiteSettings::class);
        $this->app->scoped(SiteMenu::class);
        // Lazy: nothing is read before somebody asks, so artisan and a missing database keep working.
        $this->app->scoped(CurrentEdition::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Attempts per minute per IP address. Generous, because a whole school can share one address.
        $this->limitForm('signup', 30, 'signup.create');
        $this->limitForm('competitions', 30, 'competitions.create');
        // Lower: every message may send a mail to the organisation.
        $this->limitForm('contact', 10, 'contact');

        // Per link, not per address: mail providers send one-click requests from a few addresses.
        RateLimiter::for('unsubscribe', fn (Request $request) => Limit::perMinute(10)
            ->by($request->path().'|'.$request->query('signature')));

        // The views that show names, addresses or links of the organisation.
        View::composer([
            'components.blocks.signup-form',
            'components.layouts.public',
            'components.mail.*',
            'components.public.footer',
            'components.public.nav',
            'mail.*',
            'pages.unsubscribe',
            'panel.participants.messages.show',
        ], fn (ViewContract $view) => $view->with('site', app(SiteSettings::class)));
        View::composer(['components.public.footer', 'components.public.nav'], fn (ViewContract $view) => $view->with('menu', app(SiteMenu::class)));

        // The menu of the panel shows how many messages are waiting and which edition is being worked on.
        View::composer('components.panel.nav', fn (ViewContract $view) => $view->with([
            'unreadMessages' => rescue(fn () => ContactMessage::query()->unread()->count(), 0, report: false),
            'editionChoices' => rescue(fn () => app(CurrentEdition::class)->all(), collect(), report: false),
            'workingEdition' => rescue(fn () => app(CurrentEdition::class)->forPanel(), report: false),
        ]));

        // The footer of the website shows where the edition is. It must never take a page down.
        View::composer('components.public.footer', fn (ViewContract $view) => $view->with(
            'activeEdition',
            rescue(fn () => app(CurrentEdition::class)->active(), report: false),
        ));
    }

    /** Sends a throttled visitor back to the form with a message, keeping the input. */
    private function limitForm(string $name, int $perMinute, string $form): void
    {
        RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
            ->by($request->ip())
            ->response(fn () => to_route($form)
                ->withInput()
                ->with('error', 'Je hebt dit formulier te vaak verstuurd. Wacht even en probeer het opnieuw.')));
    }
}
