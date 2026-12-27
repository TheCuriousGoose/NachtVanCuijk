<?php

use App\Enums\BlockPage;
use App\Http\Controllers\LegacyRedirectController;
use App\Http\Controllers\Public\CompetitionSignupController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\CustomPageController;
use App\Http\Controllers\Public\EventCalendarController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\SignupController;
use App\Http\Controllers\Public\SitemapController;
use App\Http\Controllers\Public\UnsubscribeController;
use App\Http\Middleware\EnsurePageIsVisible;
use App\Support\Content\PageSlugGenerator;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;

$page = fn (string $uri, BlockPage $page) => Route::get($uri, PageController::class)->defaults('page', $page->value);

$page('/', BlockPage::Home)->name('home');
$page('/about', BlockPage::About)->name('about');
$page('/signup', BlockPage::Signup)->name('signup.create');
$page('/competitions', BlockPage::Competitions)->name('competitions.create');
$page('/make-a-wish', BlockPage::Charity)->name('make-a-wish');
$page('/contact', BlockPage::Contact)->name('contact');
$page('/terms', BlockPage::Terms)->name('terms');

Route::controller(SignupController::class)->prefix('signup')->name('signup.')->group(function (): void {
    // block: a double tap must see in the session that the first request succeeded.
    Route::post('/', 'store')->middleware('throttle:signup')->block(30, 30)->name('store');
    Route::get('/confirmation', 'confirmation')->name('confirmation');
});
Route::get('/calendar/{event}.ics', EventCalendarController::class)->name('calendar');
Route::post('/competitions', [CompetitionSignupController::class, 'store'])
    ->middleware([EnsurePageIsVisible::class.':'.BlockPage::Competitions->value, 'throttle:competitions'])->name('competitions.store');
Route::post('/contact', [ContactController::class, 'store'])
    ->middleware([EnsurePageIsVisible::class.':'.BlockPage::Contact->value, 'throttle:contact'])->name('contact.store');

// The unsubscribe link of a mailing. The signature is the proof, so there is no login, and mail
// programs can POST to it (one-click unsubscribe) without a CSRF token.
Route::controller(UnsubscribeController::class)
    ->prefix('unsubscribe')
    ->name('mailings.')
    // Mail programs and ad tools append parameters to links.
    ->middleware([ValidateSignature::relative(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'gclid', 'fbclid']), 'throttle:unsubscribe'])
    ->group(function (): void {
        Route::get('/{recipient}', 'show')->name('unsubscribe');
        Route::post('/{recipient}', 'store')->withoutMiddleware(PreventRequestForgery::class)->name('unsubscribe.store');
    });

// A direct request for /index.php is mostly handled by PageController, because the web server then
// runs the front controller itself.
foreach ([
    'index.php' => 'home',
    'index_old.php' => 'home',
    'overons.php' => 'about',
    'inschrijven.php' => 'signup.create',
    'inschrijven-conformatie.php' => 'signup.create',
    'signup-processor.php' => 'home',
    'competities.php' => 'competitions.create',
    'make-a-wish.php' => 'make-a-wish',
    'contact.php' => 'contact',
    'algemene voorwaarden.php' => 'terms',
    'f1-hotlaps.php' => 'home',
    'f1-hotlaps' => 'home',
    'over-ons' => 'about',
    'inschrijven' => 'signup.create',
    'inschrijven/bevestiging' => 'signup.confirmation',
    'competities' => 'competitions.create',
    'algemene-voorwaarden' => 'terms',
] as $old => $to) {
    Route::any($old, LegacyRedirectController::class)->defaults('to', $to);
}

Route::controller(SitemapController::class)->group(function (): void {
    Route::get('sitemap.xml', 'sitemap')->name('sitemap');
    Route::get('robots.txt', 'robots')->name('robots');
});

// A fallback, so custom pages and old slugs never shadow another route, the panel's included.
Route::get('{slug}', CustomPageController::class)->where('slug', PageSlugGenerator::PATTERN)->fallback()->name('pages.custom');
