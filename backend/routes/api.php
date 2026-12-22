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

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'docschema-ai-api',
    'timestamp' => now()->toISOString(),
]));

Route::get('/metrics', [MetricsController::class, 'index']);

Route::get('/samples', [SampleDocumentController::class, 'index']);
Route::post('/samples/{slug}/extract', [SampleDocumentController::class, 'extract'])
    ->middleware('throttle:extractions');

Route::get('/templates/{template}/versions', [ExtractionTemplateController::class, 'versions']);
Route::apiResource('templates', ExtractionTemplateController::class);

Route::get('/batches', [ExtractionBatchController::class, 'index']);
Route::post('/batches', [ExtractionBatchController::class, 'store'])
    ->middleware('throttle:extractions');
Route::get('/batches/{batch}', [ExtractionBatchController::class, 'show']);
Route::get('/batches/{batch}/export', [ExtractionBatchController::class, 'export']);

Route::get('/extractions', [ExtractionJobController::class, 'index']);
Route::post('/extractions', [ExtractionJobController::class, 'store'])
    ->middleware('throttle:extractions');
Route::get('/extractions/{extractionJob}', [ExtractionJobController::class, 'show']);
Route::get('/extractions/{extractionJob}/file', [ExtractionJobController::class, 'file']);
Route::patch('/extractions/{extractionJob}/review', [ExtractionJobController::class, 'review']);
Route::post('/extractions/{extractionJob}/retry', [ExtractionJobController::class, 'retry'])
    ->middleware('throttle:extractions');
Route::delete('/extractions/{extractionJob}', [ExtractionJobController::class, 'destroy']);

Route::get('/webhooks', [WebhookEndpointController::class, 'index']);
Route::post('/webhooks', [WebhookEndpointController::class, 'store']);
Route::put('/webhooks/{webhook}', [WebhookEndpointController::class, 'update']);
Route::delete('/webhooks/{webhook}', [WebhookEndpointController::class, 'destroy']);
Route::post('/webhooks/{webhook}/test', [WebhookEndpointController::class, 'test']);
Route::get('/webhooks/{webhook}/deliveries', [WebhookEndpointController::class, 'deliveries']);
Route::post('/webhook-deliveries/{delivery}/retry', [WebhookEndpointController::class, 'retryDelivery']);

Route::get('/api-keys', [ApiKeyController::class, 'index']);
Route::post('/api-keys', [ApiKeyController::class, 'store']);
Route::delete('/api-keys/{apiKey}', [ApiKeyController::class, 'destroy']);

Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/templates', [ExtractionTemplateController::class, 'index']);
    Route::get('/extractions', [ExtractionJobController::class, 'index']);
    Route::post('/extractions', [ExtractionJobController::class, 'store'])
        ->middleware('throttle:extractions');
    Route::get('/extractions/{extractionJob}', [ExtractionJobController::class, 'show']);
    Route::get('/batches', [ExtractionBatchController::class, 'index']);
    Route::post('/batches', [ExtractionBatchController::class, 'store'])
        ->middleware('throttle:extractions');
    Route::get('/batches/{batch}', [ExtractionBatchController::class, 'show']);
    Route::get('/batches/{batch}/export', [ExtractionBatchController::class, 'export']);
});
