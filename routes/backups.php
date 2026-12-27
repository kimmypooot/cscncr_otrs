<?php

/*
|--------------------------------------------------------------------------
| Database backups
|--------------------------------------------------------------------------
|
| Owned by the backup module. In its own file rather than web.php so that
| concurrent work on separate modules cannot clobber a shared file.
|
| HRD only, without exception: a dump holds every participant PII row and every
| bcrypt hash in users_cscncr.
*/

use App\Http\Controllers\BackupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function (): void {
    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');

    // POST, never GET — a crawler or prefetcher following a link must not be
    // able to start a full database dump.
    Route::post('backups', [BackupController::class, 'store'])->name('backups.store');

    Route::get('backups/{filename}', [BackupController::class, 'download'])
        ->where('filename', '[A-Za-z0-9_.\-]+\.sql')
        ->name('backups.download');
});
