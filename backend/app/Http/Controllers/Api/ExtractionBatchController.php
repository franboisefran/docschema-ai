<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Services\ExtractionJobSubmissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExtractionBatchRequest;
use App\Http\Resources\ExtractionBatchResource;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionBatch;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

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

    public function export(Request $request, ExtractionBatch $batch): Response
    {
        $format = mb_strtolower($request->string('format', 'csv')->trim()->toString());

        if (! in_array($format, ['csv', 'json'], true)) {
            abort(422, 'Formato de exportação inválido. Use csv ou json.');
        }

        $batch->load(['template', 'jobs']);
        $fieldNames = $this->collectFieldNames($batch);

        $rows = $batch->jobs->map(function (ExtractionJob $job) use ($fieldNames): array {
            $values = [];

            foreach ($fieldNames as $fieldName) {
                $values[$fieldName] = $this->resolveFinalFieldValue($job, $fieldName);
            }

            return [
                'job_id' => $job->id,
                'original_filename' => $job->original_filename,
                'status' => $job->status->value,
                'is_deduplicated' => $job->reused_from_job_id !== null,
                'repair_attempts' => $job->repair_attempts ?? 0,
                'reviewed_at' => $job->reviewed_at?->toISOString(),
                'fields' => $values,
            ];
        })->values()->all();

        $baseFilename = Str::slug($batch->name ?: "lote-{$batch->id}") ?: 'lote';

        if ($format === 'json') {
            $payload = json_encode([
                'batch_id' => $batch->id,
                'name' => $batch->name,
                'template_slug' => $batch->template?->slug,
                'template_version' => $batch->template_version,
                'exported_at' => now()->toISOString(),
                'total_records' => count($rows),
                'records' => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

            return response($payload, 200, [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$baseFilename}.json\"",
            ]);
        }

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            abort(500, 'Não foi possível gerar o arquivo CSV.');
        }

        fwrite($handle, "\xEF\xBB\xBF");

        $headers = [
            'job_id',
            'original_filename',
            'status',
            'is_deduplicated',
            'repair_attempts',
            'reviewed_at',
            ...$fieldNames,
        ];
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            $line = [
                $row['job_id'],
                $row['original_filename'],
                $row['status'],
                $row['is_deduplicated'] ? 'true' : 'false',
                (string) $row['repair_attempts'],
                $row['reviewed_at'] ?? '',
            ];

            foreach ($fieldNames as $fieldName) {
                $line[] = $this->formatCsvValue($row['fields'][$fieldName] ?? null);
            }

            fputcsv($handle, $line);
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$baseFilename}.csv\"",
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function collectFieldNames(ExtractionBatch $batch): array
    {
        $names = [];

        foreach ($batch->jobs as $job) {
            foreach (($job->schema_snapshot ?? []) as $field) {
                if (is_array($field) && is_string($field['name'] ?? null)) {
                    $names[$field['name']] = true;
                }
            }
        }

        if ($names === [] && $batch->template !== null) {
            foreach (($batch->template->fields ?? []) as $field) {
                if (is_array($field) && is_string($field['name'] ?? null)) {
                    $names[$field['name']] = true;
                }
            }
        }

        return array_keys($names);
    }

    private function resolveFinalFieldValue(ExtractionJob $job, string $fieldName): mixed
    {
        $reviewed = $job->reviewed_data ?? [];

        if (is_array($reviewed) && array_key_exists($fieldName, $reviewed)) {
            return $reviewed[$fieldName];
        }

        $extracted = $job->extracted_data ?? [];
        $entry = is_array($extracted) ? ($extracted[$fieldName] ?? null) : null;

        if (is_array($entry) && array_key_exists('value', $entry)) {
            return $entry['value'];
        }

        return $entry;
    }

    private function formatCsvValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            return $this->neutralizeCsvFormula($value);
        }

        if (is_array($value) && array_is_list($value)) {
            $allScalars = true;

            foreach ($value as $item) {
                if (! is_scalar($item)) {
                    $allScalars = false;

                    break;
                }
            }

            if ($allScalars) {
                return $this->neutralizeCsvFormula(
                    implode('; ', array_map(static fn ($item): string => (string) $item, $value)),
                );
            }
        }

        return $this->neutralizeCsvFormula(
            json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '',
        );
    }

    private function neutralizeCsvFormula(string $value): string
    {
        if ($value === '' || preg_match('/^-\d+(\.\d+)?$/', $value) === 1) {
            return $value;
        }

        if (in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
