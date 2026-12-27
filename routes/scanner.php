<?php

use App\Http\Controllers\ScanController;
use App\Http\Controllers\ScannerController;
use App\Http\Middleware\ExpireStaffSession;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('admin')->group(function (): void {
    Route::get('trainings/{training}/scanners', [ScannerController::class, 'index'])->whereNumber('training')->name('scanners.index');
    Route::post('trainings/{training}/scanners', [ScannerController::class, 'store'])->whereNumber('training')->name('scanners.store');
    Route::delete('scanners/{scanner}', [ScannerController::class, 'destroy'])->whereNumber('scanner')->name('scanners.destroy');
});

/*
 * The phone. Not behind `maintenance`: closing the public site must not stop a training in progress.
 * The data routes have no session, because a phone reopened hours later would have lost it. They use
 * no cookies either: each request carries what the code was exchanged for.
 */
Route::prefix('scan/{token}')->name('scan.')->where(['token' => '[A-Za-z0-9]{40}'])->group(function (): void {
    Route::get('/', [ScanController::class, 'show'])->middleware(['web', NoIndex::class])
        // An old staff login on the helper's phone must not turn this page into the login page.
        ->withoutMiddleware(ExpireStaffSession::class)->name('show');
    Route::post('unlock', [ScanController::class, 'unlock'])->middleware('throttle:20,1,scan-unlock')->name('unlock');
    // Several phones at one venue share an address.
    Route::middleware('throttle:300,1,scan')->group(function (): void {
        Route::get('roster', [ScanController::class, 'roster'])->name('roster');
        Route::post('sync', [ScanController::class, 'sync'])->name('sync');
    });
});
