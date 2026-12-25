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
use App\Http\Controllers\CertificateSignatoryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    /*
     * NOT behind the 'hrd' middleware. A field office issues certificates for
     * the people it trained, exactly as it records their payments; HRD may act
     * on any office's. The boundary is per-record and lives in
     * CertificateService, which calls ParticipantService::assertCanManage() on
     * every issue and every download — a scoped list does not stop someone
     * posting another office's participant id.
     */
    Route::get('trainings/{training}/certificates', [CertificateController::class, 'index'])
        ->whereNumber('training')
        ->name('certificates.index');

    Route::post('trainings/{training}/certificates', [CertificateController::class, 'generate'])
        ->whereNumber('training')
        ->name('certificates.generate');

    Route::post('participants/{participant}/certificate', [CertificateController::class, 'store'])
        ->whereNumber('participant')
        ->name('certificates.store');

    /*
     * The only read path to a certificate PDF.
     *
     * The route takes a participant id and nothing else — no filename, no path
     * segment, no query parameter is consulted. The stored path is re-derived
     * from that participant's own row and resolved through SecureStorage, whose
     * realpath containment check is what makes a tampered stored value
     * unresolvable rather than dangerous.
     */
    Route::get('participants/{participant}/certificate', [CertificateController::class, 'download'])
        ->whereNumber('participant')
        ->name('certificates.download');
});

/* Only HRD issues certificates, because the Regional Director signs them. */
Route::middleware(['auth', 'hrd'])->group(function (): void {
    Route::get('certificate-signatory', [CertificateSignatoryController::class, 'edit'])->name('certificate-signatory.edit');
    Route::post('certificate-signatory', [CertificateSignatoryController::class, 'update'])->name('certificate-signatory.update');
    Route::get('certificate-signatory/image', [CertificateSignatoryController::class, 'image'])->name('certificate-signatory.image');
});
