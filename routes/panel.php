<?php

use App\Http\Controllers\Panel\Content\BlockController;
use App\Http\Controllers\Panel\Content\MenuColumnController;
use App\Http\Controllers\Panel\Content\MenuController;
use App\Http\Controllers\Panel\Content\PageController;
use App\Http\Controllers\Panel\Content\SponsorController;
use App\Http\Controllers\Panel\Content\TimelineController;
use App\Http\Controllers\Panel\Editions\ClassroomController;
use App\Http\Controllers\Panel\Editions\EditionChoiceController;
use App\Http\Controllers\Panel\Editions\EventController;
use App\Http\Controllers\Panel\Editions\GameController;
use App\Http\Controllers\Panel\Mail\MailingController;
use App\Http\Controllers\Panel\Mail\MailingDeliveryController;
use App\Http\Controllers\Panel\Mail\OptOutController;
use App\Http\Controllers\Panel\Mail\TestMailController;
use App\Http\Controllers\Panel\Participants\CompetitionController;
use App\Http\Controllers\Panel\Participants\MessageController;
use App\Http\Controllers\Panel\Participants\SignupConfirmationController;
use App\Http\Controllers\Panel\Participants\SignupController;
use App\Http\Controllers\Panel\System\DashboardController;
use App\Http\Controllers\Panel\System\LoginController;
use App\Http\Controllers\Panel\System\SettingsController;
use App\Http\Controllers\Panel\System\UserController;
use Illuminate\Support\Facades\Route;

// Registered in bootstrap/app.php with prefix "panel", name "panel." and the web middleware group.
// The login form uses the name panel.login for GET (form) and POST (submit).
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

// auth.session ends the sessions of a user whose password changed (the stored hash no longer matches).
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('home');
    Route::post('edition', EditionChoiceController::class)->name('edition.choose');

    Route::get('signups', [SignupController::class, 'index'])->name('signups.index');
    Route::get('signups/create', [SignupController::class, 'create'])->name('signups.create');
    Route::post('signups', [SignupController::class, 'store'])->name('signups.store');
    Route::get('signups/{signup}/edit', [SignupController::class, 'edit'])->name('signups.edit');
    // PUT saves the whole form; PATCH is only used by the present/paid toggles.
    Route::put('signups/{signup}', [SignupController::class, 'save'])->name('signups.save');
    Route::patch('signups/{signup}', [SignupController::class, 'update'])->name('signups.update');
    Route::delete('signups/{signup}', [SignupController::class, 'destroy'])->name('signups.destroy');

    Route::post('signups/{signup}/confirmation', SignupConfirmationController::class)
        ->middleware('throttle:10,1,confirmation')
        ->name('signups.confirmation');

    Route::get('competitions', [CompetitionController::class, 'index'])->name('competitions.index');

    Route::post('edities/{event}/activate', [EventController::class, 'activate'])->name('events.activate');
    Route::post('edities/{event}/open', [EventController::class, 'open'])->name('events.open');
    Route::post('edities/{event}/close', [EventController::class, 'close'])->name('events.close');
    Route::resource('edities', EventController::class)
        ->names('events')
        ->parameters(['edities' => 'event'])
        ->except('show');

    // The pages of the website, per edition, built from blocks. A block of another edition is a 404.
    Route::get('paginas', [PageController::class, 'current'])->middleware('panel.edition')->name('pages.current');
    Route::prefix('edities/{event}')->scopeBindings()->group(function () {
        Route::get('paginas/{page?}', [PageController::class, 'index'])->name('pages.index');
        Route::post('paginas/{page}/blokken', [PageController::class, 'store'])->name('pages.store');
        Route::get('voorbeeld/{page?}', [PageController::class, 'preview'])->name('pages.preview');

        Route::controller(BlockController::class)->prefix('blokken/{block}')->name('blocks.')->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::post('move', 'move')->name('move');
            Route::post('visibility', 'visibility')->name('visibility');
            Route::post('duplicate', 'duplicate')->name('duplicate');
        });
    });

    // Menu en footer: the links around every page of the website.
    Route::controller(MenuController::class)->prefix('menu')->name('menu.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('links/create', 'create')->name('create');
        Route::post('links', 'store')->name('store');
        Route::get('links/{menuItem}/edit', 'edit')->name('edit');
        Route::put('links/{menuItem}', 'update')->name('update');
        Route::delete('links/{menuItem}', 'destroy')->name('destroy');
        Route::post('links/{menuItem}/move', 'move')->name('move');
        Route::post('links/{menuItem}/visibility', 'visibility')->name('visibility');
        Route::put('button', 'button')->name('button');
        Route::put('copyright', 'copyright')->name('copyright');
        Route::post('columns', [MenuColumnController::class, 'store'])->name('columns.store');
        Route::put('columns/{menuColumn}', [MenuColumnController::class, 'update'])->name('columns.update');
        Route::delete('columns/{menuColumn}', [MenuColumnController::class, 'destroy'])->name('columns.destroy');
    });

    Route::resource('klaslokalen', ClassroomController::class)
        ->names('classrooms')
        ->parameters(['klaslokalen' => 'classroom'])
        ->except('show');

    // Messages of the contact page.
    Route::controller(MessageController::class)->prefix('berichten')->name('messages.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{contactMessage}', 'show')->whereNumber('contactMessage')->name('show');
        Route::post('{contactMessage}/unread', 'unread')->whereNumber('contactMessage')->name('unread');
        Route::delete('{contactMessage}', 'destroy')->whereNumber('contactMessage')->name('destroy');
    });

    // Pages with image uploads.
    Route::resource('games', GameController::class)->except('show');
    Route::resource('sponsors', SponsorController::class)->except('show');
    Route::resource('timeline', TimelineController::class)
        ->parameters(['timeline' => 'timelineItem'])
        ->except('show');

    // Mailings. Only a draft can be changed; the status changes have their own routes.
    Route::resource('mailings', MailingController::class);
    Route::controller(MailingController::class)->prefix('mailings/{mailing}')->name('mailings.')->group(function () {
        Route::post('duplicate', 'duplicate')->name('duplicate');
        Route::post('test', 'test')->middleware('throttle:5,1,mail-test')->name('test');
    });
    Route::controller(MailingDeliveryController::class)->prefix('mailings/{mailing}')->name('mailings.')->group(function () {
        Route::get('send', 'confirm')->name('confirm');
        Route::post('send', 'send')->name('send');
        Route::post('pause', 'pause')->name('pause');
        Route::post('resume', 'resume')->name('resume');
        Route::post('retry', 'retry')->name('retry');
    });
    Route::resource('uitschrijvingen', OptOutController::class)
        ->names('opt-outs')
        ->parameters(['uitschrijvingen' => 'optOut'])
        ->only(['index', 'store', 'destroy']);

    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('settings/general', [SettingsController::class, 'general'])->name('settings.general');
    Route::put('settings/general', [SettingsController::class, 'update'])->name('settings.general.update');
    Route::post('mail/test', TestMailController::class)->middleware('throttle:5,1,mail-test')->name('mail.test');
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');

    // Adding, changing a password and deleting: throttled per logged in user.
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::put('users/{user}/password', [UserController::class, 'password'])->name('users.password');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});

// Old plain PHP urls (/panel/*.php) moved permanently to the new pages.
$legacy = [
    'index.php' => 'panel.home',
    'login.php' => 'panel.login',
    'signups.php' => 'panel.signups.index',
    'signup-processor.php' => 'panel.signups.index',
    'competition.php' => 'panel.competitions.index',
    'sponsors.php' => 'panel.sponsors.index',
    'date.php' => 'panel.events.index',
    'classrooms.php' => 'panel.classrooms.index',
    'timeline.php' => 'panel.timeline.index',
    'settings.php' => 'panel.settings.index',
];

foreach ($legacy as $old => $name) {
    Route::get($old, fn () => redirect()->route($name, [], 301));
}

// The visual editor of the pages has its own file.
require __DIR__.'/editor.php';
