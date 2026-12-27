<?php

use App\Enums\BlockPage;
use App\Http\Controllers\LegacyRedirectController;
use App\Http\Controllers\Public\CompetitionSignupController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\SignupController;
use App\Http\Controllers\Public\UnsubscribeController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// A page that only shows its blocks.
$page = fn (string $uri, BlockPage $page) => Route::get($uri, PageController::class)->defaults('page', $page->value);

$page('/', BlockPage::Home)->name('home');
$page('/about', BlockPage::About)->name('about');
$page('/signup', BlockPage::Signup)->name('signup.create');
$page('/competitions', BlockPage::Competitions)->name('competitions.create');
$page('/make-a-wish', BlockPage::Charity)->name('make-a-wish');
$page('/contact', BlockPage::Contact)->name('contact');
$page('/terms', BlockPage::Terms)->name('terms');

Route::controller(SignupController::class)->prefix('signup')->name('signup.')->group(function (): void {
    Route::post('/', 'store')->middleware('throttle:signup')->name('store');
    Route::get('/confirmation', 'confirmation')->name('confirmation');
});
Route::post('/competitions', [CompetitionSignupController::class, 'store'])->middleware('throttle:competitions')->name('competitions.store');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

// The unsubscribe link of a mailing. The signature is the proof, so there is no login, and mail
// programs can POST to it (one-click unsubscribe) without a CSRF token.
Route::controller(UnsubscribeController::class)
    ->prefix('unsubscribe')
    ->name('mailings.')
    ->middleware(['signed:relative', 'throttle:unsubscribe'])
    ->group(function (): void {
        Route::get('/{recipient}', 'show')->name('unsubscribe');
        Route::post('/{recipient}', 'store')->withoutMiddleware(PreventRequestForgery::class)->name('unsubscribe.store');
    });

// Addresses of earlier versions of the site: the plain PHP one, the Dutch paths and the hot laps
// that are gone. Old address => route that took over. A direct request for /index.php is mostly
// handled by PageController, because the web server then runs the front controller itself.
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
