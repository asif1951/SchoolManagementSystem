<?php

use App\Http\Controllers\Library\CatalogController;
use App\Http\Controllers\Library\DashboardController;
use App\Http\Controllers\Library\DistributionController;
use App\Http\Controllers\Library\MoneyController;
use App\Http\Controllers\Library\PartyController;
use App\Http\Controllers\Library\ReportController;
use App\Http\Controllers\Library\StockController;
use App\Http\Controllers\Library\TradeController;
use App\Http\Controllers\Library\TransferController;
use Illuminate\Support\Facades\Route;

/* Library: who may do what is checked in the controllers (library.school.* · library.business.* · library.setup · library.transfer · library.approve). */
Route::prefix('library')->name('lib.')->group(function () {
    Route::get('/setup', [CatalogController::class, 'terms'])->name('terms');
    Route::post('/setup', [CatalogController::class, 'storeTerm'])->middleware('throttle:60,1')->name('terms.store');
    Route::put('/setup/{term}', [CatalogController::class, 'updateTerm'])->whereNumber('term')->middleware('throttle:60,1')->name('terms.update');
    Route::delete('/setup/{term}', [CatalogController::class, 'destroyTerm'])->whereNumber('term')->name('terms.destroy');

    Route::get('/transfers', [TransferController::class, 'index'])->name('transfers');
    Route::post('/transfers', [TransferController::class, 'store'])->middleware('throttle:30,1')->name('transfers.store');
    Route::post('/transfers/{transfer}/{decision}', [TransferController::class, 'decide'])->whereNumber('transfer')->whereIn('decision', ['approve', 'reject'])->middleware('throttle:30,1')->name('transfers.decide');

    Route::get('/search/books', [CatalogController::class, 'search'])->middleware('throttle:240,1')->name('search.books');
    Route::get('/search/parties', [PartyController::class, 'search'])->middleware('throttle:240,1')->name('search.parties');

    Route::prefix('{scope}')->whereIn('scope', ['school', 'business'])->group(function () {
        Route::get('/', [DashboardController::class, 'show'])->name('dashboard');

        Route::get('/books', [CatalogController::class, 'books'])->name('books');
        Route::post('/books', [CatalogController::class, 'storeBook'])->middleware('throttle:60,1')->name('books.store');
        Route::put('/books/{book}', [CatalogController::class, 'updateBook'])->whereNumber('book')->middleware('throttle:60,1')->name('books.update');
        Route::post('/books/{book}/public', [CatalogController::class, 'togglePublic'])->whereNumber('book')->middleware('throttle:120,1')->name('books.public');
        Route::delete('/books/{book}', [CatalogController::class, 'destroyBook'])->whereNumber('book')->name('books.destroy');

        Route::get('/stock', [StockController::class, 'index'])->name('stock');
        Route::post('/stock/adjust', [StockController::class, 'adjust'])->middleware('throttle:60,1')->name('stock.adjust');
        Route::post('/stock/receive', [StockController::class, 'receive'])->middleware('throttle:60,1')->name('stock.receive');

        Route::get('/reports/{report?}', [ReportController::class, 'show'])->name('reports');
        Route::get('/export/{report}', [ReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');
    });

    Route::prefix('school')->group(function () {
        Route::get('/distribution', [DistributionController::class, 'index'])->name('dist');
        Route::get('/distribution/students', [DistributionController::class, 'students'])->middleware('throttle:120,1')->name('dist.students');
        Route::post('/distribution', [DistributionController::class, 'store'])->middleware('throttle:30,1')->name('dist.store');
        Route::post('/distribution/{distribution}/close', [DistributionController::class, 'close'])->whereNumber('distribution')->middleware('throttle:60,1')->name('dist.close');
        Route::delete('/distribution/{distribution}', [DistributionController::class, 'destroy'])->whereNumber('distribution')->name('dist.destroy');
    });

    Route::prefix('business')->group(function () {
        Route::get('/parties/{kind}', [PartyController::class, 'index'])->whereIn('kind', ['supplier', 'customer'])->name('parties');
        Route::post('/parties', [PartyController::class, 'store'])->middleware('throttle:60,1')->name('parties.store');
        Route::put('/parties/{party}', [PartyController::class, 'update'])->whereNumber('party')->middleware('throttle:60,1')->name('parties.update');
        Route::delete('/parties/{party}', [PartyController::class, 'destroy'])->whereNumber('party')->name('parties.destroy');

        Route::get('/trades/{kind}', [TradeController::class, 'index'])->whereIn('kind', ['purchase', 'sale'])->name('trades');
        Route::get('/trades/{kind}/new', [TradeController::class, 'create'])->whereIn('kind', ['purchase', 'sale'])->name('trades.create');
        Route::post('/trades/{kind}', [TradeController::class, 'store'])->whereIn('kind', ['purchase', 'sale'])->middleware('throttle:60,1')->name('trades.store');
        Route::get('/invoice/{trade}', [TradeController::class, 'show'])->whereNumber('trade')->name('trades.show');
        Route::post('/invoice/{trade}/pay', [TradeController::class, 'pay'])->whereNumber('trade')->middleware('throttle:60,1')->name('trades.pay');
        Route::post('/invoice/{trade}/return', [TradeController::class, 'giveBack'])->whereNumber('trade')->middleware('throttle:60,1')->name('trades.return');

        Route::get('/dues', [TradeController::class, 'dues'])->name('dues');
        Route::get('/money', [MoneyController::class, 'index'])->name('money');
        Route::post('/money', [MoneyController::class, 'store'])->middleware('throttle:60,1')->name('money.store');
        Route::delete('/money/{payment}', [MoneyController::class, 'destroy'])->whereNumber('payment')->name('money.destroy');
    });
});
