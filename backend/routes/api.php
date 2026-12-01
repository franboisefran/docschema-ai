<?php

declare(strict_types=1);

use App\Http\Controllers\Api\ExtractionJobController;
use App\Http\Controllers\Api\ExtractionTemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'docschema-ai-api',
    'timestamp' => now()->toISOString(),
]));

Route::apiResource('templates', ExtractionTemplateController::class)
    ->only(['index', 'show', 'store', 'destroy']);

Route::get('/extractions', [ExtractionJobController::class, 'index']);
Route::post('/extractions', [ExtractionJobController::class, 'store']);
Route::get('/extractions/{extractionJob}', [ExtractionJobController::class, 'show']);
Route::patch('/extractions/{extractionJob}/review', [ExtractionJobController::class, 'review']);
Route::post('/extractions/{extractionJob}/retry', [ExtractionJobController::class, 'retry']);