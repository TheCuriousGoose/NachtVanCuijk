<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\CharityController;
use App\Http\Controllers\CompetitionSignupController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HotLapController;
use App\Http\Controllers\MailingUnsubscribeController;
use App\Http\Controllers\SignupController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/over-ons', AboutController::class)->name('about');

Route::controller(SignupController::class)->prefix('inschrijven')->name('signup.')->group(function (): void {
    Route::get('/', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:signup')->name('store');
    Route::get('/bevestiging', 'confirmation')->name('confirmation');
});

Route::controller(CompetitionSignupController::class)->prefix('competities')->name('competitions.')->group(function (): void {
    Route::get('/', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:competitions')->name('store');
});

Route::get('/make-a-wish', CharityController::class)->name('make-a-wish');
Route::controller(ContactController::class)->group(function (): void {
    Route::get('/contact', 'show')->name('contact');
    Route::post('/contact', 'store')->middleware('throttle:contact')->name('contact.store');
});
Route::view('/algemene-voorwaarden', 'pages.terms')->name('terms');

Route::controller(HotLapController::class)->prefix('f1-hotlaps')->name('hot-laps.')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:hot-laps')->name('store');
});

// The unsubscribe link of a mailing. The signature is the proof, so there is no login, and mail
// programs can POST to it (one-click unsubscribe) without a CSRF token.
Route::controller(MailingUnsubscribeController::class)
    ->prefix('uitschrijven')
    ->name('mailings.')
    ->middleware(['signed:relative', 'throttle:unsubscribe'])
    ->group(function (): void {
        Route::get('/{recipient}', 'show')->name('unsubscribe');
        Route::post('/{recipient}', 'store')->withoutMiddleware(PreventRequestForgery::class)->name('unsubscribe.store');
    });

// Urls of the old site. A direct request for /index.php is handled by HomeController,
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
    '/f1-hotlaps.php' => '/f1-hotlaps',
] as $old => $new) {
    Route::permanentRedirect($old, $new);
}
