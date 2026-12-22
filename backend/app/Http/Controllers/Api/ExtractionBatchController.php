<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Services\ExtractionJobSubmissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExtractionBatchRequest;
use App\Http\Resources\ExtractionBatchResource;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionBatch;
use App\Models\ExtractionTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Bus;

class ExtractionBatchController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $batches = ExtractionBatch::query()
            ->with(['template', 'jobs'])
            ->latest()
            ->limit(25)
            ->get();

        return ExtractionBatchResource::collection($batches);
    }

    public function show(ExtractionBatch $batch): ExtractionBatchResource
    {
        $batch->load([
            'template',
            'jobs' => static fn ($query) => $query->with('template')->latest(),
        ]);

        return new ExtractionBatchResource($batch);
    }

    public function store(
        StoreExtractionBatchRequest $request,
        ExtractionJobSubmissionService $submissionService,
    ): JsonResponse {
        $template = ExtractionTemplate::findOrFail($request->validated('extraction_template_id'));
        $files = $request->file('files', []);
        $forceReprocess = (bool) $request->boolean('force_reprocess', false);

        $batch = ExtractionBatch::create([
            'name' => $request->validated('name') ?: "Lote {$template->name} (".count($files).' arquivos)',
            'extraction_template_id' => $template->id,
            'template_version' => $template->version ?? 1,
            'total_files' => count($files),
            'status' => 'pending',
        ]);

        $queuedJobs = [];

        foreach ($files as $file) {
            $submitted = $submissionService->submitUploadedFile(
                template: $template,
                file: $file,
                forceReprocess: $forceReprocess,
                batchId: $batch->id,
                dispatchImmediately: false,
            );

            if (! $submitted['deduplicated']) {
                $queuedJobs[] = new ProcessDocumentExtraction($submitted['job']->id);
            }
        }

        if ($queuedJobs !== []) {
            $laravelBatch = Bus::batch($queuedJobs)
                ->name($batch->name ?? 'DocSchema Batch')
                ->allowFailures()
                ->dispatch();

            $batch->update([
                'laravel_batch_id' => $laravelBatch->id,
            ]);
        }

        $batch->refreshStatus();
        $batch->load(['template', 'jobs.template']);

        return (new ExtractionBatchResource($batch))
            ->response()
            ->setStatusCode(202);
    }
}
