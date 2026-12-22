<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Extraction\Contracts\AiExtractorDriver;
use App\Domain\Extraction\DTOs\ValidationIssue;
use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Services\ExtractionValidator;
use App\Domain\Extraction\Services\PdfTextExtractor;
use App\Models\ExtractionJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessDocumentExtraction implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function __construct(
        public readonly string $extractionJobId,
    ) {}

    public function handle(
        PdfTextExtractor $pdfExtractor,
        AiExtractorDriver $driver,
        ExtractionValidator $validator,
    ): void {
        $job = ExtractionJob::find($this->extractionJobId);

        if ($job === null) {
            return;
        }

        $job->update([
            'status' => ExtractionStatus::PROCESSING,
            'started_at' => now(),
            'error_message' => null,
            'validation_issues' => [],
            'repair_attempts' => 0,
            'repair_history' => [],
        ]);

        $absolutePath = Storage::disk('local')->path($job->stored_path);
        $text = $pdfExtractor->extract($absolutePath);

        $schemaFields = $job->snapshotFields();
        $validationRules = $job->validation_rules_snapshot ?? [];
        $confidenceThreshold = (float) ($job->confidence_threshold_snapshot ?? 0.75);
        $maxRepairAttempts = max(0, (int) config('ai.max_repair_attempts', 2));

        $result = $driver->extract($text, $schemaFields);
        $totalProcessingTimeMs = $result->processingTimeMs;
        $issues = $validator->validate($result->fields, $schemaFields, $validationRules, $confidenceThreshold);

        $repairAttempts = 0;
        $repairHistory = [];

        while ($validator->hasErrors($issues) && $repairAttempts < $maxRepairAttempts) {
            $repairAttempts++;
            $issuesBefore = array_map(
                static fn (ValidationIssue $issue): array => $issue->toArray(),
                $issues,
            );

            $repairContext = $validator->buildRepairContext($issues, $result->fields);
            $result = $driver->extract($text, $schemaFields, $repairContext);
            $totalProcessingTimeMs += $result->processingTimeMs;

            $issues = $validator->validate($result->fields, $schemaFields, $validationRules, $confidenceThreshold);

            $repairHistory[] = [
                'attempt' => $repairAttempts,
                'issues_before_count' => count($issuesBefore),
                'issues_before' => $issuesBefore,
                'issues_after_count' => count($issues),
                'processing_time_ms' => $result->processingTimeMs,
            ];
        }

        $serializedIssues = array_map(
            static fn (ValidationIssue $issue): array => $issue->toArray(),
            $issues,
        );

        $finalStatus = $serializedIssues !== []
            ? ExtractionStatus::NEEDS_REVIEW
            : ExtractionStatus::COMPLETED;

        $job->update([
            'status' => $finalStatus,
            'extracted_data' => $result->fieldsToArray(),
            'validation_issues' => $serializedIssues,
            'repair_attempts' => $repairAttempts,
            'repair_history' => $repairHistory,
            'driver' => $result->driver,
            'model' => $result->model,
            'processing_time_ms' => $totalProcessingTimeMs,
            'completed_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        ExtractionJob::whereKey($this->extractionJobId)->update([
            'status' => ExtractionStatus::FAILED,
            'error_message' => $exception?->getMessage() ?? 'Unknown extraction error',
            'completed_at' => now(),
        ]);
    }
}
