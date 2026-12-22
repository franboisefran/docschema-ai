<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Services\ExtractionJobSubmissionService;
use App\Domain\Extraction\Services\ReviewDiffCalculator;
use App\Domain\Extraction\Services\WebhookDispatcher;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewExtractionJobRequest;
use App\Http\Requests\StoreExtractionJobRequest;
use App\Http\Resources\ExtractionJobResource;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

class ExtractionJobController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ExtractionJob::query()->with('template');

        if ($status = $request->string('status')->trim()->toString()) {
            if ($enum = ExtractionStatus::tryFrom($status)) {
                $query->where('status', $enum->value);
            }
        }

        if ($templateId = $request->string('template_id')->trim()->toString()) {
            $query->where('extraction_template_id', $templateId);
        }

        if ($batchId = $request->string('batch_id')->trim()->toString()) {
            $query->where('extraction_batch_id', $batchId);
        }

        if ($search = $request->string('search')->trim()->toString()) {
            $query->whereRaw('LOWER(original_filename) LIKE ?', ['%'.mb_strtolower($search).'%']);
        }

        $jobs = $query
            ->latest()
            ->limit(50)
            ->get();

        return ExtractionJobResource::collection($jobs);
    }

    public function show(ExtractionJob $extractionJob): ExtractionJobResource
    {
        $extractionJob->load('template');

        return new ExtractionJobResource($extractionJob);
    }

    public function file(ExtractionJob $extractionJob): BinaryFileResponse
    {
        if (! $extractionJob->stored_path || ! Storage::disk('local')->exists($extractionJob->stored_path)) {
            abort(404, 'Arquivo PDF não encontrado.');
        }

        $asciiFallback = preg_replace(
            '/[^A-Za-z0-9._-]/',
            '_',
            Str::ascii($extractionJob->original_filename),
        ) ?: 'document.pdf';

        return response()->file(
            Storage::disk('local')->path($extractionJob->stored_path),
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => HeaderUtils::makeDisposition(
                    HeaderUtils::DISPOSITION_INLINE,
                    $extractionJob->original_filename,
                    $asciiFallback,
                ),
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Content-Security-Policy' => "default-src 'none'; script-src 'none'",
            ],
        );
    }

    public function store(
        StoreExtractionJobRequest $request,
        ExtractionJobSubmissionService $submissionService,
    ): JsonResponse {
        $template = ExtractionTemplate::findOrFail($request->validated('extraction_template_id'));
        $file = $request->file('file');
        $forceReprocess = (bool) $request->boolean('force_reprocess', false);

        $submitted = $submissionService->submitUploadedFile(
            template: $template,
            file: $file,
            forceReprocess: $forceReprocess,
        );

        $job = $submitted['job']->load('template');

        return (new ExtractionJobResource($job))
            ->additional(['meta' => ['deduplicated' => $submitted['deduplicated']]])
            ->response()
            ->setStatusCode($submitted['deduplicated'] ? 200 : 202);
    }

    public function review(
        ReviewExtractionJobRequest $request,
        ExtractionJob $extractionJob,
        ReviewDiffCalculator $diffCalculator,
        WebhookDispatcher $webhookDispatcher,
    ): ExtractionJobResource {
        $reviewedData = $request->validated('reviewed_data');
        $diff = $diffCalculator->compute($extractionJob->extracted_data ?? [], $reviewedData);
        $shouldApprove = $request->boolean('approve', true);

        $updates = [
            'reviewed_data' => $reviewedData,
            'review_diff' => $diff,
            'reviewed_at' => now(),
        ];

        if ($shouldApprove && $extractionJob->status === ExtractionStatus::NEEDS_REVIEW) {
            $updates['status'] = ExtractionStatus::COMPLETED;
        }

        $extractionJob->update($updates);
        $extractionJob->refresh();
        $extractionJob->load('template');

        $webhookDispatcher->dispatchJobEvent('extraction.reviewed', $extractionJob);
        $extractionJob->batch?->refreshStatus();

        return new ExtractionJobResource($extractionJob);
    }

    public function retry(ExtractionJob $extractionJob): JsonResponse
    {
        if ($extractionJob->status === ExtractionStatus::PROCESSING) {
            return response()->json([
                'message' => 'Extraction job is already processing.',
            ], 409);
        }

        $extractionJob->update([
            'status' => ExtractionStatus::PENDING,
            'reused_from_job_id' => null,
            'error_message' => null,
            'validation_issues' => [],
            'repair_attempts' => 0,
            'repair_history' => [],
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'total_tokens' => null,
            'estimated_cost_usd' => null,
            'started_at' => null,
            'completed_at' => null,
        ]);

        ProcessDocumentExtraction::dispatch($extractionJob->id);

        $extractionJob->load('template');

        return (new ExtractionJobResource($extractionJob))
            ->response()
            ->setStatusCode(202);
    }

    public function destroy(ExtractionJob $extractionJob): JsonResponse
    {
        $storedPath = $extractionJob->stored_path;
        $extractionJob->delete();

        if (
            $storedPath
            && Storage::disk('local')->exists($storedPath)
            && ExtractionJob::where('stored_path', $storedPath)->doesntExist()
        ) {
            Storage::disk('local')->delete($storedPath);
        }

        return response()->json(status: 204);
    }
}
