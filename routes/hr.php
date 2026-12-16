<?php

use App\Http\Controllers\Hr\CommitteeController;
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\LeaveController;
use App\Http\Controllers\Hr\SettingsController;
use App\Http\Controllers\Hr\TrainingController;
use Illuminate\Support\Facades\Route;

/*
| HR module (included inside the signed-in group of web.php). Each controller checks who may do what.
| {kind} is "teachers" or "staff": both sections share the same controllers.
*/

Route::prefix('hr')->name('hr.')->group(function () {
    Route::controller(CommitteeController::class)->group(function () {
        Route::get('/reminders', 'reminders')->name('reminders');
        Route::get('/committees', 'index')->name('committees');
        Route::post('/committees', 'store')->name('committees.store');
        Route::prefix('committees/{committee}')->name('committees.')->whereNumber('committee')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::get('/approval', 'approval')->name('approval');
            Route::post('/members', 'storeMember')->name('members.store');
            Route::put('/members/{member}', 'updateMember')->whereNumber('member')->name('members.update');
            Route::delete('/members/{member}', 'destroyMember')->whereNumber('member')->name('members.destroy');
            Route::post('/meetings', 'storeMeeting')->name('meetings.store');
            Route::put('/meetings/{meeting}', 'updateMeeting')->whereNumber('meeting')->name('meetings.update');
            Route::get('/meetings/{meeting}/document', 'minutes')->whereNumber('meeting')->name('meetings.document');
        });
    });

    Route::prefix('leave')->name('leave.')->controller(LeaveController::class)->group(function () {
        Route::get('/apply', 'apply')->name('apply');
        Route::post('/', 'store')->name('store');
        Route::get('/preview', 'preview')->middleware('throttle:240,1')->name('preview');
        Route::get('/approval', 'approval')->name('approval');
        Route::post('/{leave}/decide', 'decide')->whereNumber('leave')->name('decide');
        Route::post('/{leave}/cancel', 'cancel')->whereNumber('leave')->name('cancel');
        Route::get('/{leave}/document', 'document')->whereNumber('leave')->name('document');
        Route::get('/balance', 'balance')->name('balance');
        Route::get('/reports', 'reports')->name('reports');
        Route::get('/reports/print', 'print')->middleware('throttle:30,1')->name('reports.print');
        Route::get('/today', 'today')->name('today');
        Route::get('/types', 'types')->name('types');
        Route::post('/types', 'storeType')->name('types.store');
        Route::put('/types/{type}', 'updateType')->whereNumber('type')->name('types.update');
        Route::delete('/types/{type}', 'destroyType')->whereNumber('type')->name('types.destroy');
    });

    Route::prefix('settings')->controller(SettingsController::class)->group(function () {
        Route::get('/', 'index')->name('settings');
        Route::post('/', 'store')->name('settings.store');
        Route::put('/{option}', 'update')->whereNumber('option')->name('settings.update');
        Route::delete('/{option}', 'destroy')->whereNumber('option')->name('settings.destroy');
    });

    Route::prefix('{kind}')->whereIn('kind', ['teachers', 'staff'])->group(function () {
        Route::prefix('training')->name('training')->controller(TrainingController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/print', 'print')->middleware('throttle:30,1')->name('.print');
            Route::post('/', 'store')->name('.store');
            Route::put('/{training}', 'update')->whereNumber('training')->name('.update');
            Route::delete('/{training}', 'destroy')->whereNumber('training')->name('.destroy');
            Route::get('/{training}/certificate', 'certificate')->whereNumber('training')->name('.certificate');
        });

        Route::name('people.')->controller(EmployeeController::class)->group(function () {
            Route::get('/', 'current')->name('current');
            Route::get('/old', 'old')->name('old');
            Route::put('/website-fields', 'websiteFields')->name('website-fields');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::prefix('{employee}')->whereNumber('employee')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('/edit', 'edit')->name('edit');
                Route::put('/', 'update')->name('update');
                Route::delete('/', 'destroy')->name('destroy');
                Route::post('/status', 'status')->name('status');
                Route::post('/login', 'login')->name('login');
                Route::get('/signature', 'signature')->name('signature');
                Route::post('/documents', 'storeDocument')->name('documents.store');
                Route::get('/documents/{document}', 'document')->whereNumber('document')->name('documents.show');
                Route::delete('/documents/{document}', 'destroyDocument')->whereNumber('document')->name('documents.destroy');
            });
        });
    });
});
