<?php

use App\Http\Controllers\RefundController;
use Illuminate\Support\Facades\Route;

/* HRD only: these pages show bank accounts. */
Route::middleware(['auth', 'hrd'])->prefix('admin/refunds')->name('refunds.')->group(function (): void {
    Route::get('/', [RefundController::class, 'index'])->name('index');
    Route::post('{refund}/advance', [RefundController::class, 'advance'])->whereNumber('refund')->name('advance');
    Route::post('{refund}/decline', [RefundController::class, 'decline'])->whereNumber('refund')->name('decline');
});
