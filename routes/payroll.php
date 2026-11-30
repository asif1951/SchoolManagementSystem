<?php

use App\Http\Controllers\Payroll\LoanController;
use App\Http\Controllers\Payroll\SetupController;
use App\Http\Controllers\Payroll\SheetController;
use Illuminate\Support\Facades\Route;

/*
| Payroll (Accounts module, included inside the signed-in group of web.php). Each controller checks who may do what.
*/

Route::prefix('payroll')->name('pay.')->group(function () {
    Route::controller(SheetController::class)->group(function () {
        Route::get('/', 'index')->name('sheets');
        Route::post('/', 'store')->name('sheets.store');
        Route::get('/sheets/{sheet}', 'show')->whereNumber('sheet')->name('sheet');
        Route::post('/sheets/{sheet}/recalculate', 'recalculate')->whereNumber('sheet')->name('sheet.recalculate');
        Route::delete('/sheets/{sheet}/items/{item}', 'remove')->whereNumber(['sheet', 'item'])->name('sheet.remove');
        Route::post('/sheets/{sheet}/cancel', 'cancel')->whereNumber('sheet')->name('sheet.cancel');
        Route::post('/sheets/{sheet}/submit', 'submit')->whereNumber('sheet')->name('sheet.submit');
        Route::post('/sheets/{sheet}/decide', 'decide')->whereNumber('sheet')->name('sheet.decide');
        Route::post('/sheets/{sheet}/reverse', 'reverse')->whereNumber('sheet')->name('sheet.reverse');
        Route::post('/sheets/{sheet}/pay', 'pay')->whereNumber('sheet')->name('sheet.pay');
        Route::post('/payments/{payment}/reverse', 'reversePayment')->whereNumber('payment')->name('payment.reverse');
        Route::get('/sheets/{sheet}/payslips', 'payslips')->whereNumber('sheet')->name('sheet.payslips');
        Route::get('/sheets/{sheet}/bank-advice', 'advice')->whereNumber('sheet')->name('sheet.advice');
    });

    Route::controller(SetupController::class)->group(function () {
        Route::get('/heads', 'heads')->name('heads');
        Route::post('/heads', 'storeHead')->name('heads.store');
        Route::put('/heads/{head}', 'updateHead')->whereNumber('head')->name('heads.update');
        Route::delete('/heads/{head}', 'destroyHead')->whereNumber('head')->name('heads.destroy');
        Route::put('/settings', 'saveSettings')->name('settings');
        Route::get('/structures', 'structures')->name('structures');
        Route::put('/structures/{employee}', 'saveStructure')->whereNumber('employee')->name('structures.save');
    });

    Route::controller(LoanController::class)->group(function () {
        Route::get('/advances', 'index')->name('loans');
        Route::post('/advances', 'store')->name('loans.store');
        Route::put('/advances/{loan}', 'update')->whereNumber('loan')->name('loans.update');
        Route::post('/advances/{loan}/cancel', 'cancel')->whereNumber('loan')->name('loans.cancel');
    });
});
