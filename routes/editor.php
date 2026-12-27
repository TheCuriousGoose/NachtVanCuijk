<?php

use App\Http\Controllers\Panel\Content\EditorController;
use Illuminate\Support\Facades\Route;

// Everything but "show" and "document" answers JSON; send "Accept: application/json".
Route::middleware(['auth', 'auth.session'])
    ->prefix('events/{event}/pages/{page}/editor')
    ->name('editor.')
    ->controller(EditorController::class)
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('document', 'document')->name('document');
        Route::put('draft', 'update')->middleware('throttle:120,1,editor-draft')->name('draft');
        Route::delete('draft', 'discard')->middleware('throttle:20,1,editor-discard')->name('discard');
        Route::post('render', 'render')->middleware('throttle:240,1,editor-render')->name('render');
        Route::post('photos', 'photo')->middleware('throttle:60,1,editor-photo')->name('photos');
        Route::post('publish', 'publish')->middleware('throttle:20,1,editor-publish')->name('publish');
    });
