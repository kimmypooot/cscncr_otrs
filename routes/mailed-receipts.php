<?php

use App\Http\Controllers\MailedReceiptController;
use App\Http\Controllers\MyMailedReceiptController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

/* HRD only: these pages show home addresses. */
Route::middleware(['auth', 'hrd'])->prefix('admin/mailed-receipts')->name('mailed-receipts.')->group(function (): void {
    Route::get('/', [MailedReceiptController::class, 'index'])->name('index');
    Route::post('settings', [MailedReceiptController::class, 'settings'])->name('settings');
    Route::get('{receipt}/proof', [MailedReceiptController::class, 'proof'])->whereNumber('receipt')->name('proof');
    Route::post('{receipt}/advance', [MailedReceiptController::class, 'advance'])->whereNumber('receipt')->name('advance');
    Route::post('{receipt}/decline', [MailedReceiptController::class, 'decline'])->whereNumber('receipt')->name('decline');
});

/* The participant's side, open the way My Trainings is: the session decides whose. */
Route::middleware(['maintenance', NoIndex::class, 'throttle:100,5'])->prefix('participant/my-trainings/{participant}/mailed-receipt')->name('my-trainings.mailed-receipt.')->group(function (): void {
    Route::post('/', [MyMailedReceiptController::class, 'store'])->whereNumber('participant')->name('store');
    Route::post('cancel', [MyMailedReceiptController::class, 'cancel'])->whereNumber('participant')->name('cancel');
});
