<?php

use App\Http\Controllers\IdCards\CardController;
use App\Http\Controllers\IdCards\DesignController;
use Illuminate\Support\Facades\Route;

/* ID Cards: who may do what is checked in the controllers (idcards.view · idcards.issue · idcards.design). */
Route::prefix('id-cards')->name('idcards.')->group(function () {
    Route::controller(DesignController::class)->prefix('designs')->name('designs.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
        Route::post('/upload', 'upload')->middleware('throttle:60,1')->name('upload');
        Route::get('/{design}/edit', 'edit')->whereNumber('design')->name('edit');
        Route::put('/{design}', 'update')->whereNumber('design')->middleware('throttle:60,1')->name('update');
        Route::post('/{design}/copy', 'copy')->whereNumber('design')->name('copy');
        Route::post('/{design}/default', 'makeDefault')->whereNumber('design')->name('default');
        Route::delete('/{design}', 'destroy')->whereNumber('design')->name('destroy');
    });

    Route::controller(CardController::class)->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('/people', 'people')->middleware('throttle:120,1')->name('people');
        Route::post('/issue', 'issue')->middleware('throttle:30,1')->name('issue');
        Route::get('/history', 'history')->name('history');
        Route::get('/batches/{batch}/print', 'print')->whereNumber('batch')->name('print');
        Route::post('/batches/{batch}/printed', 'printed')->whereNumber('batch')->middleware('throttle:60,1')->name('printed');
        Route::post('/cards/{card}/void', 'void')->whereNumber('card')->name('void');
        Route::get('/{type}', 'create')->whereIn('type', ['student', 'teacher', 'staff'])->name('create');
    });
});
