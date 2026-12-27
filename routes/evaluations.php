<?php

use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\MyEvaluationController;
use App\Http\Controllers\SpeakerController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'hrd'])->prefix('admin')->group(function (): void {
    Route::get('speakers', [SpeakerController::class, 'index'])->name('speakers.index');
    Route::post('speakers', [SpeakerController::class, 'store'])->name('speakers.store');
    Route::get('speakers/{speaker}', [SpeakerController::class, 'show'])->whereNumber('speaker')->name('speakers.show');
    Route::put('speakers/{speaker}', [SpeakerController::class, 'update'])->whereNumber('speaker')->name('speakers.update');

    Route::get('trainings/{training}/evaluations', [EvaluationController::class, 'index'])->whereNumber('training')->name('evaluations.index');
    Route::put('trainings/{training}/speakers', [EvaluationController::class, 'assign'])->whereNumber('training')->name('evaluations.assign');
    Route::get('trainings/{training}/evaluations/codes', [EvaluationController::class, 'codes'])->whereNumber('training')->name('evaluations.codes');
});

Route::middleware(['maintenance', NoIndex::class])->group(function (): void {
    // Printed on the day's QR code: codes on paper stop working if this address changes.
    Route::get('evaluate/{training}/{day}', [MyEvaluationController::class, 'scan'])->whereNumber('training')->where('day', '[1-5]')->name('evaluate');
    Route::get('my-trainings/{participant}/evaluation/{day}', [MyEvaluationController::class, 'show'])->whereNumber('participant')->where('day', '[1-5]')->name('my-trainings.evaluation');
    Route::post('my-trainings/{participant}/evaluation/{day}', [MyEvaluationController::class, 'store'])
        ->whereNumber('participant')->where('day', '[1-5]')->middleware('throttle:300,5')->name('my-trainings.evaluation.store');
});
