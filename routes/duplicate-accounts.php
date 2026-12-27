<?php

use App\Http\Controllers\DuplicateAccountController;
use Illuminate\Support\Facades\Route;

/* Temporary, HRD only: it moves registrations of every office between accounts. */
Route::middleware(['auth', 'hrd'])->prefix('admin/duplicate-accounts')->name('duplicate-accounts.')->group(function (): void {
    Route::get('/', [DuplicateAccountController::class, 'index'])->name('index');
    Route::post('{key}/merge', [DuplicateAccountController::class, 'merge'])->where('key', '[a-f0-9]{40}')->name('merge');
    Route::post('{key}/keep-apart', [DuplicateAccountController::class, 'keepApart'])->where('key', '[a-f0-9]{40}')->name('keep-apart');
    Route::post('decisions/{merge}/undo', [DuplicateAccountController::class, 'undo'])->whereNumber('merge')->name('undo');
});
