<?php

use App\Http\Controllers\Sms\DashboardController;
use App\Http\Controllers\Sms\GatewayController;
use App\Http\Controllers\Sms\ReportController;
use App\Http\Controllers\Sms\RuleController;
use App\Http\Controllers\Sms\SendController;
use App\Http\Controllers\Sms\TemplateController;
use Illuminate\Support\Facades\Route;

/* SMS: who may do what is checked in the controllers (sms.view · sms.send · sms.templates · sms.setup). */
Route::prefix('sms')->name('sms.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::controller(GatewayController::class)->prefix('setup')->name('setup.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::put('/{gateway}', 'update')->whereNumber('gateway')->middleware('throttle:30,1')->name('update');
        Route::delete('/{gateway}', 'destroy')->whereNumber('gateway')->name('destroy');
        Route::post('/{gateway}/default', 'makeDefault')->whereNumber('gateway')->name('default');
        Route::post('/{gateway}/balance', 'balance')->whereNumber('gateway')->middleware('throttle:20,1')->name('balance');
        Route::post('/{gateway}/test', 'test')->whereNumber('gateway')->middleware('throttle:10,1')->name('test');
        Route::put('/rules/{rule}', [RuleController::class, 'update'])->whereNumber('rule')->middleware('throttle:30,1')->name('rules.update');
    });

    Route::controller(TemplateController::class)->prefix('templates')->name('templates.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
        Route::put('/{template}', 'update')->whereNumber('template')->middleware('throttle:60,1')->name('update');
        Route::delete('/{template}', 'destroy')->whereNumber('template')->name('destroy');
        Route::post('/categories', 'storeCategory')->middleware('throttle:60,1')->name('categories.store');
        Route::put('/categories/{category}', 'updateCategory')->whereNumber('category')->middleware('throttle:60,1')->name('categories.update');
        Route::delete('/categories/{category}', 'destroyCategory')->whereNumber('category')->name('categories.destroy');
    });

    Route::controller(SendController::class)->prefix('send')->name('send.')->group(function () {
        Route::get('/', 'create')->name('create');
        Route::post('/preview', 'preview')->middleware('throttle:60,1')->name('preview');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
        Route::get('/students', 'students')->middleware('throttle:240,1')->name('students');
    });

    Route::controller(ReportController::class)->prefix('report')->name('report.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->middleware('throttle:20,1')->name('export');
        Route::get('/{message}', 'show')->whereNumber('message')->name('show');
        Route::post('/{message}/retry', 'retry')->whereNumber('message')->middleware('throttle:30,1')->name('retry');
        Route::post('/{message}/cancel', 'cancel')->whereNumber('message')->middleware('throttle:30,1')->name('cancel');
    });
});
