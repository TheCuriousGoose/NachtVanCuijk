<?php

use App\Enums\BlockPage;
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
$page('/over-ons', BlockPage::About)->name('about');
$page('/inschrijven', BlockPage::Signup)->name('signup.create');
$page('/competities', BlockPage::Competitions)->name('competitions.create');
$page('/make-a-wish', BlockPage::Charity)->name('make-a-wish');
$page('/contact', BlockPage::Contact)->name('contact');
$page('/algemene-voorwaarden', BlockPage::Terms)->name('terms');

Route::controller(SignupController::class)->prefix('inschrijven')->name('signup.')->group(function (): void {
    Route::post('/', 'store')->middleware('throttle:signup')->name('store');
    Route::get('/bevestiging', 'confirmation')->name('confirmation');
});
Route::post('/competities', [CompetitionSignupController::class, 'store'])->middleware('throttle:competitions')->name('competitions.store');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

// The F1 hot laps are gone; screens and bookmarks that still ask for them land on the home page.
Route::permanentRedirect('/f1-hotlaps', '/');

// The unsubscribe link of a mailing. The signature is the proof, so there is no login, and mail
// programs can POST to it (one-click unsubscribe) without a CSRF token.
Route::controller(UnsubscribeController::class)
    ->prefix('uitschrijven')
    ->name('mailings.')
    ->middleware(['signed:relative', 'throttle:unsubscribe'])
    ->group(function (): void {
        Route::get('/{recipient}', 'show')->name('unsubscribe');
        Route::post('/{recipient}', 'store')->withoutMiddleware(PreventRequestForgery::class)->name('unsubscribe.store');
    });

// Urls of the old site. A direct request for /index.php is handled by PageController,
// because the web server then runs the front controller itself.
foreach ([
    '/index.php' => '/',
    '/index_old.php' => '/',
    '/overons.php' => '/over-ons',
    '/inschrijven.php' => '/inschrijven',
    '/inschrijven-conformatie.php' => '/inschrijven',
    '/signup-processor.php' => '/',
    '/competities.php' => '/competities',
    '/make-a-wish.php' => '/make-a-wish',
    '/contact.php' => '/contact',
    '/algemene voorwaarden.php' => '/algemene-voorwaarden',
    '/f1-hotlaps.php' => '/',
] as $old => $new) {
    Route::permanentRedirect($old, $new);
}
