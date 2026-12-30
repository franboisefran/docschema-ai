<?php

declare(strict_types=1);

use App\Http\Controllers\Api\ApiKeyController;
use App\Http\Controllers\Api\ExtractionBatchController;
use App\Http\Controllers\Api\ExtractionJobController;
use App\Http\Controllers\Api\ExtractionTemplateController;
use App\Http\Controllers\Api\MetricsController;
use App\Http\Controllers\Api\SampleDocumentController;
use App\Http\Controllers\Api\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

// Sistema & Telemetria
Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'docschema-ai-api',
    'timestamp' => now()->toISOString(),
]));

Route::get('/metrics', [MetricsController::class, 'index']);

// Documentos de amostra
Route::prefix('samples')->controller(SampleDocumentController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/{slug}/extract', 'extract')->middleware('throttle:extractions');
});

// Templates & versões
Route::get('/templates/{template}/versions', [ExtractionTemplateController::class, 'versions']);
Route::apiResource('templates', ExtractionTemplateController::class);

// Lotes
Route::prefix('batches')->controller(ExtractionBatchController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:extractions');
    Route::get('/{batch}', 'show');
    Route::get('/{batch}/export', 'export');
});

// Extrações
Route::prefix('extractions')->controller(ExtractionJobController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:extractions');
    Route::get('/{extractionJob}', 'show');
    Route::get('/{extractionJob}/file', 'file');
    Route::patch('/{extractionJob}/review', 'review');
    Route::post('/{extractionJob}/retry', 'retry')->middleware('throttle:extractions');
    Route::delete('/{extractionJob}', 'destroy');
});

// Integrações: Webhooks & API Keys
Route::controller(WebhookEndpointController::class)->group(function (): void {
    Route::get('/webhooks', 'index');
    Route::post('/webhooks', 'store')->middleware('throttle:integrations');
    Route::put('/webhooks/{webhook}', 'update')->middleware('throttle:integrations');
    Route::delete('/webhooks/{webhook}', 'destroy')->middleware('throttle:integrations');
    Route::post('/webhooks/{webhook}/test', 'test')->middleware('throttle:integrations');
    Route::get('/webhooks/{webhook}/deliveries', 'deliveries');
    Route::post('/webhook-deliveries/{delivery}/retry', 'retryDelivery')->middleware('throttle:integrations');
});

Route::prefix('api-keys')->controller(ApiKeyController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:integrations');
    Route::delete('/{apiKey}', 'destroy')->middleware('throttle:integrations');
});

// API v1 autenticada (Sanctum)
Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/templates', [ExtractionTemplateController::class, 'index']);

    Route::prefix('extractions')->controller(ExtractionJobController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('throttle:extractions');
        Route::get('/{extractionJob}', 'show');
    });

    Route::prefix('batches')->controller(ExtractionBatchController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('throttle:extractions');
        Route::get('/{batch}', 'show');
        Route::get('/{batch}/export', 'export');
    });
});
