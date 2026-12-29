<?php

use App\Http\Controllers\Fees\ApprovalController;
use App\Http\Controllers\Fees\CancellationController;
use App\Http\Controllers\Fees\CollectionController;
use App\Http\Controllers\Fees\GenerationController;
use App\Http\Controllers\Fees\OnlineController;
use App\Http\Controllers\Fees\ReceiptController;
use App\Http\Controllers\Fees\ReportController;
use App\Http\Controllers\Fees\SetupController;
use App\Http\Controllers\Fees\SlipController;
use Illuminate\Support\Facades\Route;

/*
| Student fees (Accounts module, included inside the signed-in group of web.php). Each controller checks who may do what.
*/

Route::prefix('fees')->name('fee.')->group(function () {
    Route::controller(CollectionController::class)->group(function () {
        Route::get('/', 'index')->name('collect');
        Route::post('/students/{student}/quote', 'quote')->whereNumber('student')->name('quote');
        Route::post('/students/{student}/collect', 'store')->whereNumber('student')->name('collect.store');
    });

    // pay slips to print before paying: one student (?student=) or a whole class (?class_id=)
    Route::get('/slips', [SlipController::class, 'print'])->middleware('throttle:60,1')->name('slips');

    Route::controller(ReceiptController::class)->group(function () {
        Route::get('/receipts', 'index')->name('receipts');
        Route::get('/receipts/{receipt}', 'show')->whereNumber('receipt')->name('receipt');
        Route::post('/receipts/{receipt}/printed', 'printed')->whereNumber('receipt')->name('receipt.printed');
    });

    Route::controller(ApprovalController::class)->group(function () {
        Route::get('/waivers', 'waivers')->name('waivers');
        Route::post('/waivers', 'storeWaiver')->name('waivers.store');
        Route::post('/waiver-types', 'saveType')->name('waiver-types');
        Route::post('/waivers/{waiver}/decide', 'decideWaiver')->whereNumber('waiver')->name('waivers.decide');
        Route::post('/waivers/{waiver}/end', 'endWaiver')->whereNumber('waiver')->name('waivers.end');
        Route::get('/requests', 'requests')->name('requests');
        Route::post('/receipts/{receipt}/cancel', 'cancel')->whereNumber('receipt')->name('receipt.cancel');
        Route::post('/refunds', 'refund')->name('refunds.store');
        Route::post('/requests/{feeRequest}/decide', 'decide')->whereNumber('feeRequest')->name('requests.decide');
    });

    Route::controller(CancellationController::class)->group(function () {
        Route::get('/cancellations', 'index')->name('cancellations');
        Route::post('/cancellations', 'store')->name('cancellations.store');
        Route::get('/cancellations/{cancellation}/dues', 'items')->whereNumber('cancellation')->name('cancellations.items');
        Route::post('/cancellations/{cancellation}/decide', 'decide')->whereNumber('cancellation')->name('cancellations.decide');
    });

    // what was paid on the website, and the gateway's settings
    Route::controller(OnlineController::class)->group(function () {
        Route::get('/online', 'index')->name('online');
        Route::put('/online/setup', 'save')->middleware('throttle:20,1')->name('online.setup');
        Route::post('/online/{payment}/resolve', 'resolve')->whereNumber('payment')->name('online.resolve');
    });

    Route::controller(GenerationController::class)->group(function () {
        Route::get('/generate', 'index')->name('generate');
        Route::post('/generate', 'run')->name('generate.run');
        Route::put('/generate/auto', 'saveAuto')->name('generate.auto');
    });

    Route::controller(ReportController::class)->group(function () {
        Route::get('/dues', 'dues')->name('dues');
        Route::get('/dues/print', 'printDues')->name('dues.print');
        Route::get('/ledger', 'ledger')->name('ledger');
        Route::get('/ledger/{student}/print', 'printLedger')->whereNumber('student')->name('ledger.print');
    });

    Route::controller(SetupController::class)->group(function () {
        Route::get('/heads', 'heads')->name('heads');
        Route::post('/heads', 'storeHead')->name('heads.store');
        Route::put('/heads/{head}', 'updateHead')->whereNumber('head')->name('heads.update');
        Route::delete('/heads/{head}', 'destroyHead')->whereNumber('head')->name('heads.destroy');
        Route::get('/setup', 'amounts')->name('setup');
        Route::put('/setup', 'saveAmounts')->name('setup.save');
        Route::post('/overrides', 'saveOverride')->name('overrides.save');
        Route::delete('/overrides/{override}', 'destroyOverride')->whereNumber('override')->name('overrides.destroy');
        Route::get('/rules', 'rules')->name('rules');
        Route::put('/rules', 'saveRules')->name('rules.save');
        Route::post('/rules/special', 'saveRuleOverride')->name('rules.special');
        Route::delete('/rules/special/{override}', 'destroyRuleOverride')->whereNumber('override')->name('rules.special.destroy');
        Route::get('/receipt-settings', 'receipt')->name('receipt-settings');
        Route::put('/receipt-settings', 'saveReceipt')->name('receipt-settings.save');
        Route::post('/receipt-settings/signature', 'signature')->name('receipt-settings.signature');
    });
});
