<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewExtractionJobRequest;
use App\Http\Requests\StoreExtractionJobRequest;
use App\Http\Resources\ExtractionJobResource;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ExtractionJobController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $jobs = ExtractionJob::query()
            ->with('template')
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

    public function store(StoreExtractionJobRequest $request): JsonResponse
    {
        $template = ExtractionTemplate::findOrFail($request->validated('extraction_template_id'));
        $file = $request->file('file');

        $storedPath = $file->storeAs(
            'extractions',
            Str::uuid()->toString().'.pdf',
            'local',
        );

        $job = ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'file_size_bytes' => $file->getSize(),
            'status' => ExtractionStatus::PENDING,
            'schema_snapshot' => $template->fields,
        ]);

        ProcessDocumentExtraction::dispatch($job->id);

        $job->load('template');

        return (new ExtractionJobResource($job))
            ->response()
            ->setStatusCode(202);
    }

    public function review(ReviewExtractionJobRequest $request, ExtractionJob $extractionJob): ExtractionJobResource
    {
        $extractionJob->update([
            'reviewed_data' => $request->validated('reviewed_data'),
        ]);

        $extractionJob->load('template');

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
            'error_message' => null,
            'started_at' => null,
            'completed_at' => null,
        ]);

        ProcessDocumentExtraction::dispatch($extractionJob->id);

        $extractionJob->load('template');

        return (new ExtractionJobResource($extractionJob))
            ->response()
            ->setStatusCode(202);
    }
}