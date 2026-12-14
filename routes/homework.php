<?php

use App\Http\Controllers\HomeworkController;
use Illuminate\Support\Facades\Route;

/* Homework (included inside the signed-in group of web.php). The controller and service check who may do what. */

Route::prefix('homework')->name('homework')->controller(HomeworkController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/list', 'history')->name('.list');
    Route::put('/', 'save')->middleware('throttle:240,1')->name('.save');
    Route::delete('/{homework}', 'destroy')->whereNumber('homework')->name('.destroy');
});
