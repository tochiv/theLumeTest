<?php

use App\Http\Controllers\MeasurementController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PromptImportController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::post('projects', [ProjectController::class, 'store']);

// Номер длиннее 18 цифр в базу не поместится, а значит, такой записи точно нет.
$number = '[0-9]{1,18}';

Route::where(['project' => $number, 'import' => $number, 'measurement' => $number])->group(function () {
    Route::post('projects/{project}/prompts/import', [PromptImportController::class, 'store']);
    Route::get('imports/{import}', [PromptImportController::class, 'show']);

    Route::post('projects/{project}/measurements', [MeasurementController::class, 'store']);
    Route::get('measurements/{measurement}/report', [ReportController::class, 'show'])->name('measurements.report');
});
