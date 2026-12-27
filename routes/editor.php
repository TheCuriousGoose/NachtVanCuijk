<?php

use App\Http\Controllers\Panel\Content\EditorController;
use Illuminate\Support\Facades\Route;

// The visual page editor, loaded by routes/panel.php (prefix "panel", name "panel.", web).
// Everything but "show" and "document" answers JSON; send "Accept: application/json".
Route::middleware(['auth', 'auth.session'])
    ->prefix('edities/{event}/paginas/{page}/bewerken')
    ->name('editor.')
    ->controller(EditorController::class)
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('document', 'document')->name('document');
        // Saving and rendering follow typing, so their limits are generous; they are per user.
        Route::put('draft', 'update')->middleware('throttle:120,1,editor-draft')->name('draft');
        Route::delete('draft', 'discard')->middleware('throttle:20,1,editor-discard')->name('discard');
        Route::post('render', 'render')->middleware('throttle:240,1,editor-render')->name('render');
        Route::post('photos', 'photo')->middleware('throttle:60,1,editor-photo')->name('photos');
        Route::post('publish', 'publish')->middleware('throttle:20,1,editor-publish')->name('publish');
    });
