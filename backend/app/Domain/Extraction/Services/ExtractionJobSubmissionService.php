<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ExtractionJobSubmissionService
{
    /**
     * @return array{job: ExtractionJob, deduplicated: bool}
     */
    public function submitUploadedFile(
        ExtractionTemplate $template,
        UploadedFile $file,
        bool $forceReprocess = false,
        ?string $batchId = null,
        bool $dispatchImmediately = true,
    ): array {
        $realPath = $file->getRealPath();
        $sha256 = $realPath !== false ? (hash_file('sha256', $realPath) ?: '') : '';

        if (! $forceReprocess && $sha256 !== '') {
            $existing = $this->findReusableJob($sha256, $template);

            if ($existing !== null) {
                $cloned = $this->cloneFromExisting(
                    existing: $existing,
                    template: $template,
                    originalFilename: $file->getClientOriginalName(),
                    batchId: $batchId,
                );

                return ['job' => $cloned, 'deduplicated' => true];
            }
        }

        $storedPath = $file->storeAs(
            'extractions',
            Str::uuid()->toString().'.pdf',
            'local',
        );

        $job = $this->createPendingJob(
            template: $template,
            originalFilename: $file->getClientOriginalName(),
            storedPath: $storedPath,
            fileSizeBytes: (int) $file->getSize(),
            sha256: $sha256 !== '' ? $sha256 : null,
            batchId: $batchId,
            dispatchImmediately: $dispatchImmediately,
        );

        return ['job' => $job, 'deduplicated' => false];
    }

    /**
     * @return array{job: ExtractionJob, deduplicated: bool}
     */
    public function submitRawPdf(
        ExtractionTemplate $template,
        string $filename,
        string $binaryContent,
        bool $forceReprocess = false,
        ?string $batchId = null,
        bool $dispatchImmediately = true,
    ): array {
        $sha256 = hash('sha256', $binaryContent);

        if (! $forceReprocess) {
            $existing = $this->findReusableJob($sha256, $template);

            if ($existing !== null) {
                $cloned = $this->cloneFromExisting(
                    existing: $existing,
                    template: $template,
                    originalFilename: $filename,
                    batchId: $batchId,
                );

                return ['job' => $cloned, 'deduplicated' => true];
            }
        }

        $storedPath = 'extractions/'.Str::uuid()->toString().'.pdf';
        Storage::disk('local')->put($storedPath, $binaryContent);

        $job = $this->createPendingJob(
            template: $template,
            originalFilename: $filename,
            storedPath: $storedPath,
            fileSizeBytes: strlen($binaryContent),
            sha256: $sha256,
            batchId: $batchId,
            dispatchImmediately: $dispatchImmediately,
        );

        return ['job' => $job, 'deduplicated' => false];
    }

    private function findReusableJob(string $sha256, ExtractionTemplate $template): ?ExtractionJob
    {
        return ExtractionJob::query()
            ->where('file_sha256', $sha256)
            ->where('extraction_template_id', $template->id)
            ->where('template_version', $template->version ?? 1)
            ->whereIn('status', [
                ExtractionStatus::COMPLETED->value,
                ExtractionStatus::NEEDS_REVIEW->value,
            ])
            ->whereNotNull('extracted_data')
            ->latest('completed_at')
            ->first();
    }

    private function cloneFromExisting(
        ExtractionJob $existing,
        ExtractionTemplate $template,
        string $originalFilename,
        ?string $batchId,
    ): ExtractionJob {
        $now = now();

        return ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'extraction_batch_id' => $batchId,
            'template_version' => $template->version ?? 1,
            'original_filename' => $originalFilename,
            'stored_path' => $existing->stored_path,
            'file_size_bytes' => $existing->file_size_bytes,
            'file_sha256' => $existing->file_sha256,
            'reused_from_job_id' => $existing->reused_from_job_id ?? $existing->id,
            'status' => $existing->status,
            'schema_snapshot' => $existing->schema_snapshot,
            'validation_rules_snapshot' => $existing->validation_rules_snapshot ?? [],
            'confidence_threshold_snapshot' => $existing->confidence_threshold_snapshot ?? 0.75,
            'extracted_data' => $existing->extracted_data,
            'validation_issues' => $existing->validation_issues ?? [],
            'repair_attempts' => 0,
            'repair_history' => [],
            'driver' => $existing->driver,
            'model' => $existing->model,
            'processing_time_ms' => 0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'estimated_cost_usd' => 0.0,
            'started_at' => $now,
            'completed_at' => $now,
        ]);
    }

    private function createPendingJob(
        ExtractionTemplate $template,
        string $originalFilename,
        string $storedPath,
        int $fileSizeBytes,
        ?string $sha256,
        ?string $batchId,
        bool $dispatchImmediately,
    ): ExtractionJob {
        $job = ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'extraction_batch_id' => $batchId,
            'template_version' => $template->version ?? 1,
            'original_filename' => $originalFilename,
            'stored_path' => $storedPath,
            'file_size_bytes' => $fileSizeBytes,
            'file_sha256' => $sha256,
            'status' => ExtractionStatus::PENDING,
            'schema_snapshot' => $template->fields,
            'validation_rules_snapshot' => $template->validation_rules ?? [],
            'confidence_threshold_snapshot' => $template->confidence_threshold ?? 0.75,
        ]);

        if ($dispatchImmediately) {
            ProcessDocumentExtraction::dispatch($job->id);
        }

        return $job;
    }
}
