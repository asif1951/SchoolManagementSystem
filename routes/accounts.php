<?php

use App\Http\Controllers\Accounts\CashController;
use App\Http\Controllers\Accounts\ChartController;
use App\Http\Controllers\Accounts\YearController;
use Illuminate\Support\Facades\Route;

/*
| Accounts module (included inside the signed-in group of web.php). Each controller checks who may do what.
*/

Route::prefix('accounts')->name('acc.')->group(function () {
    Route::controller(\App\Http\Controllers\Accounts\MoneyController::class)->group(function () {
        Route::get('/income-expense', 'index')->name('money');
        Route::post('/income-expense', 'store')->middleware('throttle:60,1')->name('money.store');
        Route::put('/income-expense/{entry}', 'update')->whereNumber('entry')->middleware('throttle:60,1')->name('money.update');
        Route::delete('/income-expense/{entry}', 'destroy')->whereNumber('entry')->name('money.destroy');
    });

    Route::controller(ChartController::class)->group(function () {
        Route::get('/chart', 'index')->name('chart');
        Route::post('/chart', 'store')->name('chart.store');
        Route::put('/chart/{account}', 'update')->whereNumber('account')->name('chart.update');
        Route::delete('/chart/{account}', 'destroy')->whereNumber('account')->name('chart.destroy');
    });

    Route::controller(YearController::class)->group(function () {
        Route::get('/years', 'index')->name('years');
        Route::post('/years', 'store')->name('years.store');
        Route::put('/years/{year}', 'update')->whereNumber('year')->name('years.update');
        Route::post('/years/{year}/activate', 'activate')->whereNumber('year')->name('years.activate');
        Route::post('/years/{year}/close', 'close')->whereNumber('year')->name('years.close');
        Route::delete('/years/{year}', 'destroy')->whereNumber('year')->name('years.destroy');
        Route::put('/numbering', 'numbering')->name('numbering');
        Route::get('/opening-balances', 'opening')->name('opening');
        Route::put('/opening-balances', 'saveOpening')->name('opening.save');
    });

    Route::controller(CashController::class)->group(function () {
        Route::get('/cash-bank', 'index')->name('cash');
        Route::post('/cash-bank', 'store')->name('cash.store');
        Route::put('/cash-bank/{cash}', 'update')->whereNumber('cash')->name('cash.update');
        Route::delete('/cash-bank/{cash}', 'destroy')->whereNumber('cash')->name('cash.destroy');
        Route::get('/payment-methods', 'methods')->name('methods');
        Route::post('/payment-methods', 'storeMethod')->name('methods.store');
        Route::put('/payment-methods/{method}', 'updateMethod')->whereNumber('method')->name('methods.update');
        Route::delete('/payment-methods/{method}', 'destroyMethod')->whereNumber('method')->name('methods.destroy');
    });
});
