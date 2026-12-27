<?php

use App\Http\Controllers\EmailLogController;
use App\Http\Controllers\EmailTemplateController;
use Illuminate\Support\Facades\Route;

/* For every office: EmailLog::scopeVisibleTo() keeps each to its own participants. */
Route::get('admin/email-log', EmailLogController::class)->middleware('auth')->name('email-log.index');

/* HRD words the emails; every office sends them. {key} is a built-in email's code or a template's id. */
Route::middleware(['auth', 'hrd'])->prefix('admin/email-templates')->name('email-templates.')->group(function (): void {
    Route::get('/', [EmailTemplateController::class, 'index'])->name('index');
    Route::get('create', [EmailTemplateController::class, 'create'])->name('create');
    Route::post('/', [EmailTemplateController::class, 'store'])->name('store');
    Route::post('preview', [EmailTemplateController::class, 'preview'])->middleware('throttle:60,1')->name('preview');

    Route::where(['key' => 'acknowledgment|zoom|advisory|[0-9]+'])->group(function (): void {
        Route::get('{key}/edit', [EmailTemplateController::class, 'edit'])->name('edit');
        Route::put('{key}', [EmailTemplateController::class, 'update'])->name('update');
        Route::delete('{key}', [EmailTemplateController::class, 'destroy'])->name('destroy');
    });
});
