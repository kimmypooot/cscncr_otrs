<?php

/*
|--------------------------------------------------------------------------
| Certificates
|--------------------------------------------------------------------------
|
| Owned by the certificate module. Kept in its own file rather than in web.php
| so that concurrent work on separate modules cannot clobber a shared file.
|
| Generated PDFs live outside the web root; every read goes through an
| authenticated endpoint that re-checks per-office ownership.
*/

use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CertificateListController;
use App\Http\Controllers\CertificateSignatoryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('admin')->group(function (): void {
    /*
     * NOT behind the 'hrd' middleware: a field office views and downloads the
     * certificates of its own participants. CertificateService checks each one.
     */
    Route::get('trainings/{training}/certificates', [CertificateController::class, 'index'])->whereNumber('training')->name('certificates.index');
    Route::get('certificates/{certificate}/file', [CertificateController::class, 'file'])->whereNumber('certificate')->name('certificates.file');
    Route::get('certificates/zip', [CertificateController::class, 'zip'])->name('certificates.zip');
    Route::get('participants/{participant}/certificate', [CertificateController::class, 'download'])->whereNumber('participant')->name('certificates.download');
});

/* Only HRD issues certificates, because the Regional Director signs them. */
Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function (): void {
    Route::post('trainings/{training}/certificates', [CertificateController::class, 'generate'])->whereNumber('training')->name('certificates.generate');
    Route::post('participants/{participant}/certificate', [CertificateController::class, 'store'])->whereNumber('participant')->name('certificates.store');
    Route::post('certificates/email', [CertificateController::class, 'email'])->name('certificates.email');
    Route::post('certificates/regenerate', [CertificateController::class, 'regenerate'])->name('certificates.regenerate');

    Route::get('certificate-lists', [CertificateListController::class, 'index'])->name('certificate-lists.index');
    Route::post('certificate-lists', [CertificateListController::class, 'store'])->name('certificate-lists.store');
    Route::get('certificate-lists/{batch}', [CertificateListController::class, 'show'])->whereNumber('batch')->name('certificate-lists.show');

    Route::get('certificate-signatory', [CertificateSignatoryController::class, 'edit'])->name('certificate-signatory.edit');
    Route::post('certificate-signatory/{signer}', [CertificateSignatoryController::class, 'update'])->name('certificate-signatory.update');
    Route::get('certificate-signatory/{signer}/image', [CertificateSignatoryController::class, 'image'])->name('certificate-signatory.image');
});
