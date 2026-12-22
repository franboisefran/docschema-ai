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
            ],
        );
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
            'template_version' => $template->version ?? 1,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'file_size_bytes' => $file->getSize(),
            'status' => ExtractionStatus::PENDING,
            'schema_snapshot' => $template->fields,
            'validation_rules_snapshot' => $template->validation_rules ?? [],
            'confidence_threshold_snapshot' => $template->confidence_threshold ?? 0.75,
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
            'validation_issues' => [],
            'repair_attempts' => 0,
            'repair_history' => [],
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
        if ($extractionJob->stored_path && Storage::disk('local')->exists($extractionJob->stored_path)) {
            Storage::disk('local')->delete($extractionJob->stored_path);
        }

        $extractionJob->delete();

        return response()->json(status: 204);
    }
}
