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

Route::get('/templates/{template}/versions', [ExtractionTemplateController::class, 'versions']);
Route::apiResource('templates', ExtractionTemplateController::class);

Route::get('/extractions', [ExtractionJobController::class, 'index']);
Route::post('/extractions', [ExtractionJobController::class, 'store']);
Route::get('/extractions/{extractionJob}', [ExtractionJobController::class, 'show']);
Route::get('/extractions/{extractionJob}/file', [ExtractionJobController::class, 'file']);
Route::patch('/extractions/{extractionJob}/review', [ExtractionJobController::class, 'review']);
Route::post('/extractions/{extractionJob}/retry', [ExtractionJobController::class, 'retry']);
Route::delete('/extractions/{extractionJob}', [ExtractionJobController::class, 'destroy']);
