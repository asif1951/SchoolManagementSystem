<?php

use App\Http\Controllers\ClassTestController;
use Illuminate\Support\Facades\Route;

/* Class tests (included inside the signed-in group of web.php). The controller and service check who may do what. */

Route::prefix('class-tests')->name('class-tests')->controller(ClassTestController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store')->name('.store');
    Route::get('/{test}', 'show')->whereNumber('test')->name('.show');
    Route::put('/{test}', 'update')->whereNumber('test')->name('.update');
    Route::get('/{test}/result', 'result')->whereNumber('test')->name('.result');
    Route::get('/{test}/result/print', 'printResult')->whereNumber('test')->middleware('throttle:60,1')->name('.result.print');
    Route::put('/{test}/marks', 'marks')->whereNumber('test')->middleware('throttle:240,1')->name('.marks');
    Route::put('/{test}/publish', 'publish')->whereNumber('test')->name('.publish');
    Route::delete('/{test}', 'destroy')->whereNumber('test')->name('.destroy');
});
