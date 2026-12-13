<?php

use App\Http\Controllers\ExamSettingsController;
use App\Http\Controllers\Exams\DutyController;
use App\Http\Controllers\Exams\HallController;
use App\Http\Controllers\Exams\MarkController;
use App\Http\Controllers\Exams\PerformanceController;
use App\Http\Controllers\Exams\PrintController;
use App\Http\Controllers\Exams\ResultController;
use App\Http\Controllers\Exams\RoutineController;
use App\Http\Controllers\Exams\SetupController;
use Illuminate\Support\Facades\Route;

/*
| Exam Module (included inside the signed-in group of web.php). Each controller checks who may do what, and for which
| class and subject (see App\Services\Exams\Access).
*/

Route::prefix('exam')->name('exam.')->group(function () {
    // Exam Routine: the date and time of each paper (filtered and paged on the server)
    Route::controller(RoutineController::class)->prefix('routine')->name('routine')->group(function () {
        Route::get('/', 'index');
        Route::get('/print', 'print')->middleware('throttle:30,1')->name('.print');
        Route::get('/create', 'create')->name('.create');
        Route::get('/days', 'days')->middleware('throttle:120,1')->name('.days');
        Route::get('/source', 'source')->middleware('throttle:120,1')->name('.source');
        Route::post('/bulk', 'bulk')->name('.bulk');
        Route::delete('/class/{class}', 'destroyClass')->whereNumber('class')->name('.class.destroy');
        Route::post('/', 'store')->name('.store');
        Route::put('/{schedule}', 'update')->whereNumber('schedule')->name('.update');
        Route::delete('/{schedule}', 'destroy')->whereNumber('schedule')->name('.destroy');
    });

    // Exam Duty: the teachers of each room on each exam day
    Route::controller(DutyController::class)->prefix('duty')->name('duty')->group(function () {
        Route::get('/', 'index');
        Route::get('/print', 'print')->middleware('throttle:30,1')->name('.print');
        Route::put('/', 'save')->name('.save');
    });

    // Exam Setup
    Route::controller(SetupController::class)->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::get('/list', 'index')->name('list');
        Route::post('/', 'store')->name('store');
        Route::put('/policy', 'policy')->name('policy');
        Route::put('/{exam}', 'update')->whereNumber('exam')->name('update');
        Route::delete('/{exam}', 'destroy')->whereNumber('exam')->name('destroy');
        Route::post('/{exam}/status', 'status')->whereNumber('exam')->name('status');
        Route::put('/{exam}/config', 'config')->whereNumber('exam')->name('config');
    });

    Route::middleware('can:exams.manage')->controller(ExamSettingsController::class)->group(function () {
        Route::post('/grading-scales', 'storeScale')->name('scales.store');
        Route::put('/grading-scales/{scale}', 'updateScale')->name('scales.update');
        Route::post('/grading-scales/{scale}/default', 'makeDefaultScale')->name('scales.default');
        Route::delete('/grading-scales/{scale}', 'destroyScale')->name('scales.destroy');
        Route::post('/mark-parts', 'storeType')->name('types.store');
        Route::put('/mark-parts/{type}', 'updateType')->name('types.update');
        Route::delete('/mark-parts/{type}', 'destroyType')->name('types.destroy');
    });

    Route::controller(HallController::class)->group(function () {
        Route::get('/admit-cards', 'admit')->name('admit');
        Route::post('/admit-cards', 'issue')->name('admit.issue');
        Route::post('/admit-cards/revoke', 'revoke')->name('admit.revoke');
        Route::get('/seat-plan', 'seats')->name('seats');
        Route::get('/seat-tokens', 'tokens')->name('tokens');
        Route::post('/seat-plan', 'arrange')->name('seats.arrange');
        Route::post('/seat-plan/clear', 'clear')->name('seats.clear');
        Route::post('/rooms', 'room')->name('rooms.save');
        Route::delete('/rooms/{room}', 'destroyRoom')->whereNumber('room')->name('rooms.destroy');
        Route::get('/summary', 'summary')->name('summary');
        Route::post('/attendance', 'attendance')->name('attendance');
    });

    // Mark
    Route::prefix('marks')->controller(MarkController::class)->group(function () {
        Route::get('/entry', 'entry')->name('marks.entry');
        Route::get('/class-entry', 'classEntry')->name('marks.class');
        Route::get('/blank-sheet', 'blank')->name('marks.blank');
        Route::put('/', 'save')->name('marks.save');
        Route::post('/lock', 'lock')->name('marks.lock');
    });

    // Result
    Route::prefix('results')->controller(ResultController::class)->group(function () {
        Route::get('/exam-wise', 'examWise')->name('results.exam');
        Route::get('/class-wise', 'classWise')->name('results.class');
        Route::post('/action', 'action')->name('results.action');
        Route::get('/student', 'student')->name('results.student');
        Route::get('/performance', [PerformanceController::class, 'index'])->name('results.performance');
        Route::get('/reports', 'reports')->name('results.reports');
        Route::get('/import', 'import')->name('results.import');
        Route::get('/import/template', 'template')->name('results.template');
        Route::post('/import/preview', 'preview')->middleware('throttle:30,1')->name('results.preview');
        Route::get('/export', 'export')->name('results.export');
        Route::get('/export/file', 'file')->middleware('throttle:20,1')->name('results.file');
    });

    Route::prefix('print')->name('print.')->controller(PrintController::class)->group(function () {
        Route::get('/admit-cards', 'admit')->name('admit');
        Route::get('/seat-plan', 'seats')->name('seats');
        Route::get('/seat-tokens', 'tokens')->name('tokens');
        Route::get('/blank-sheet', 'blank')->name('blank');
        Route::get('/tabulation', 'tabulation')->name('tabulation');
        Route::get('/marksheets', 'marksheets')->name('marksheets');
        Route::get('/report', 'report')->name('report');
        Route::get('/summary', 'summary')->name('summary');
        Route::get('/performance', [\App\Http\Controllers\Exams\PerformanceController::class, 'print'])->middleware('throttle:30,1')->name('performance');
    });
});
