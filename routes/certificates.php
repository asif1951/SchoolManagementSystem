<?php

use App\Http\Controllers\Certificates\IssueController;
use App\Http\Controllers\Certificates\RecordController;
use App\Http\Controllers\Certificates\TemplateController;
use App\Http\Controllers\Certificates\TypeController;
use Illuminate\Support\Facades\Route;

/* Certificates: who may do what is checked in the controllers (certificates.view · certificates.issue · certificates.setup). */
Route::prefix('certificates')->name('certs.')->group(function () {
    Route::get('/', [RecordController::class, 'home'])->name('home');

    Route::controller(TypeController::class)->prefix('types')->name('types.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
        Route::put('/{type}', 'update')->whereNumber('type')->middleware('throttle:60,1')->name('update');
        Route::delete('/{type}', 'destroy')->whereNumber('type')->name('destroy');
    });

    Route::controller(TemplateController::class)->prefix('templates')->name('templates.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
        Route::post('/upload', 'upload')->middleware('throttle:60,1')->name('upload');
        Route::get('/{template}/edit', 'edit')->whereNumber('template')->name('edit');
        Route::put('/{template}', 'update')->whereNumber('template')->middleware('throttle:60,1')->name('update');
        Route::post('/{template}/copy', 'copy')->whereNumber('template')->name('copy');
        Route::post('/{template}/default', 'makeDefault')->whereNumber('template')->name('default');
        Route::delete('/{template}', 'destroy')->whereNumber('template')->name('destroy');
    });

    Route::controller(IssueController::class)->group(function () {
        Route::get('/issue', 'create')->name('issue.create');
        Route::get('/people', 'people')->middleware('throttle:120,1')->name('people');
        Route::post('/issue', 'store')->middleware('throttle:30,1')->name('issue.store');
        Route::get('/batches/{batch}/print', 'print')->whereNumber('batch')->name('print');
        Route::post('/batches/{batch}/printed', 'printed')->whereNumber('batch')->middleware('throttle:60,1')->name('printed');
    });

    Route::controller(RecordController::class)->group(function () {
        Route::get('/report', 'report')->name('report');
        Route::get('/report/export', 'export')->middleware('throttle:20,1')->name('export');
        Route::get('/delivery', 'delivery')->name('delivery');
        Route::post('/delivery', 'deliver')->middleware('throttle:60,1')->name('deliver');
        Route::get('/records/{issue}/history', 'history')->whereNumber('issue')->name('history');
        Route::post('/records/{issue}/link', 'link')->whereNumber('issue')->name('link');
        Route::post('/records/{issue}/void', 'void')->whereNumber('issue')->name('void');
    });
});
