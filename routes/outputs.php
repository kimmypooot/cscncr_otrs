<?php

use App\Http\Controllers\TrainingOutputController;
use Illuminate\Support\Facades\Route;

/* For every office: TrainingOutputService keeps each to its own participants. */
Route::middleware('auth')->prefix('admin')->group(function (): void {
    Route::get('trainings/{training}/outputs', [TrainingOutputController::class, 'index'])->whereNumber('training')->name('outputs.index');
    Route::post('trainings/{training}/outputs', [TrainingOutputController::class, 'collect'])->whereNumber('training')->middleware('hrd')->name('outputs.collect');
    Route::post('participants/{participant}/outputs/{day}', [TrainingOutputController::class, 'decide'])
        ->whereNumber('participant')->where('day', '[1-5]')->name('outputs.decide');
});
