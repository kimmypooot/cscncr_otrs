<?php

use App\Http\Controllers\TestRecordController;
use Illuminate\Support\Facades\Route;

/* Temporary, HRD only: it deletes records of every office. */
Route::middleware(['auth', 'hrd'])->prefix('admin/test-records')->name('test-records.')->group(function (): void {
    Route::get('/', [TestRecordController::class, 'index'])->name('index');
    Route::delete('/', [TestRecordController::class, 'destroy'])->middleware('throttle:20,1')->name('destroy');
});
