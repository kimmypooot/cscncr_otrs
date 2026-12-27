<?php

use App\Http\Controllers\AgencyRequestController;
use App\Http\Controllers\MyAgencyRequestController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'hrd'])->prefix('admin/training-requests')->name('agency-requests.')->group(function (): void {
    Route::get('/', [AgencyRequestController::class, 'index'])->name('index');
    Route::get('files/{file}', [AgencyRequestController::class, 'download'])->whereNumber('file')->name('file');
    Route::prefix('{agencyRequest}')->whereNumber('agencyRequest')->group(function (): void {
        Route::post('handle', [AgencyRequestController::class, 'handle'])->name('handle');
        Route::post('ord-told', [AgencyRequestController::class, 'ordTold'])->name('ord-told');
        Route::post('training-added', [AgencyRequestController::class, 'trainingAdded'])->name('training-added');
        Route::post('requirements', [AgencyRequestController::class, 'requirements'])->name('requirements');
        Route::post('complete', [AgencyRequestController::class, 'complete'])->name('complete');
        Route::post('decline', [AgencyRequestController::class, 'decline'])->name('decline');
    });
});

/* The agency's side, open the way My Trainings is: the session decides whose. */
Route::middleware(['maintenance', NoIndex::class])->prefix('participant/my-trainings/training-requests')->name('my-trainings.agency-requests.')->group(function (): void {
    Route::get('/', [MyAgencyRequestController::class, 'index'])->name('index');
    Route::get('files/{file}', [MyAgencyRequestController::class, 'download'])->whereNumber('file')->name('file');
    Route::middleware('throttle:100,5')->group(function (): void {
        Route::post('/', [MyAgencyRequestController::class, 'store'])->name('store');
        Route::post('{agencyRequest}/confirm', [MyAgencyRequestController::class, 'confirm'])->whereNumber('agencyRequest')->name('confirm');
        Route::post('{agencyRequest}/documents', [MyAgencyRequestController::class, 'document'])->whereNumber('agencyRequest')->name('document');
        Route::post('{agencyRequest}/cancel', [MyAgencyRequestController::class, 'cancel'])->whereNumber('agencyRequest')->name('cancel');
    });
});
