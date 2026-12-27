<?php

/*
|--------------------------------------------------------------------------
| HRD office tools — HRD ONLY
|--------------------------------------------------------------------------
|
| Report of Collections, the activity log, the HRD calendar and the maintenance switch. The
| switch closes the public pages of BOTH applications, so it is a PUT.
*/

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\CollectionsReportController;
use App\Http\Controllers\DemandReportController;
use App\Http\Controllers\HrdCalendarController;
use App\Http\Controllers\LandingContentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SiteMaintenanceController;
use App\Http\Controllers\SupervisoryController;
use App\Http\Controllers\VisitorController;
use App\Http\Controllers\WaitlistController;
use App\Support\LandingContent;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function (): void {
    Route::get('collections', [CollectionsReportController::class, 'index'])->name('collections.index');
    Route::get('collections/export', [CollectionsReportController::class, 'export'])->name('collections.export');

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

    Route::get('demand', [DemandReportController::class, 'index'])->name('demand.index');
    Route::get('demand/export', [DemandReportController::class, 'export'])->name('demand.export');

    Route::get('supervisory-courses', [SupervisoryController::class, 'index'])->name('supervisory.index');
    Route::put('supervisory-courses', [SupervisoryController::class, 'update'])->name('supervisory.update');

    Route::get('waitlist', [WaitlistController::class, 'index'])->name('waitlist.index');
    Route::delete('waitlist/{slotRequest}', [WaitlistController::class, 'destroy'])->whereNumber('slotRequest')->name('waitlist.destroy');

    Route::get('activity-log', ActivityLogController::class)->name('activity-log');

    Route::get('visitors', VisitorController::class)->name('visitors.index');

    Route::get('site-maintenance', [SiteMaintenanceController::class, 'edit'])->name('site-maintenance.edit');
    Route::put('site-maintenance', [SiteMaintenanceController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('site-maintenance.update');
    Route::put('site-maintenance/courier', [SiteMaintenanceController::class, 'courier'])
        ->middleware('throttle:20,1')
        ->name('site-maintenance.courier');

    Route::get('landing-page', [LandingContentController::class, 'edit'])->name('landing-page.edit');
    // POST, not PUT: PHP reads uploaded files from a POST only.
    Route::post('landing-page/{section}', [LandingContentController::class, 'update'])
        ->whereIn('section', LandingContent::SECTIONS)->middleware('throttle:60,1')->name('landing-page.update');
    Route::delete('landing-page/{section}', [LandingContentController::class, 'restore'])
        ->whereIn('section', LandingContent::SECTIONS)->name('landing-page.restore');

    Route::get('hrd-calendar', [HrdCalendarController::class, 'index'])->name('hrd-calendar.index');
    Route::post('hrd-calendar', [HrdCalendarController::class, 'store'])->name('hrd-calendar.store');
    Route::put('hrd-calendar/{event}', [HrdCalendarController::class, 'update'])->whereNumber('event')->name('hrd-calendar.update');
    Route::delete('hrd-calendar/{event}', [HrdCalendarController::class, 'destroy'])->whereNumber('event')->name('hrd-calendar.destroy');
});
