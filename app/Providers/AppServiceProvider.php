<?php

namespace App\Providers;

use App\Models\ContactMessage;
use App\Services\SiteMenu;
use App\Services\SiteSettings;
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

        // The menu of the panel shows how many messages are waiting.
        View::composer('components.panel.nav', fn (ViewContract $view) => $view->with(
            'unreadMessages',
            rescue(fn () => ContactMessage::query()->unread()->count(), 0, report: false),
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
