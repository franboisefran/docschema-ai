<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Extraction\Contracts\AiExtractorDriver;
use App\Domain\Extraction\DTOs\ValidationIssue;
use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Exceptions\AiGuardrailException;
use App\Domain\Extraction\Exceptions\ExtractionException;
use App\Domain\Extraction\Services\AiBudgetGuard;
use App\Domain\Extraction\Services\ExtractionValidator;
use App\Domain\Extraction\Services\PdfTextExtractor;
use App\Domain\Extraction\Services\TokenCostCalculator;
use App\Domain\Extraction\Services\WebhookDispatcher;
use App\Models\ExtractionJob;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessDocumentExtraction implements ShouldQueue
{
    use Batchable, Queueable;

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
        ?TokenCostCalculator $costCalculator = null,
        ?WebhookDispatcher $webhookDispatcher = null,
        ?AiBudgetGuard $budgetGuard = null,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $costCalculator ??= new TokenCostCalculator;
        $webhookDispatcher ??= new WebhookDispatcher;
        $budgetGuard ??= new AiBudgetGuard;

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

        $job->batch?->refreshStatus();

        $absolutePath = Storage::disk('local')->path($job->stored_path);
        $text = $pdfExtractor->extract($absolutePath);
        $budgetGuard->assertInputWithinLimit($text);
        $budgetGuard->assertWithinDailyBudget();

        $schemaFields = $job->snapshotFields();
        $validationRules = $job->validation_rules_snapshot ?? [];
        $confidenceThreshold = (float) ($job->confidence_threshold_snapshot ?? 0.75);
        $maxRepairAttempts = max(0, (int) config('ai.max_repair_attempts', 2));

        $result = $driver->extract($text, $schemaFields);
        $totalProcessingTimeMs = $result->processingTimeMs;
        $promptTokens = $result->promptTokens;
        $completionTokens = $result->completionTokens;
        $totalTokens = $result->totalTokens;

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

            if ($result->promptTokens !== null) {
                $promptTokens = ($promptTokens ?? 0) + $result->promptTokens;
            }

            if ($result->completionTokens !== null) {
                $completionTokens = ($completionTokens ?? 0) + $result->completionTokens;
            }

            if ($result->totalTokens !== null) {
                $totalTokens = ($totalTokens ?? 0) + $result->totalTokens;
            }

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

        $estimatedCostUsd = $costCalculator->calculate(
            $result->model,
            $promptTokens,
            $completionTokens,
        );

        $job->update([
            'status' => $finalStatus,
            'extracted_data' => $result->fieldsToArray(),
            'validation_issues' => $serializedIssues,
            'repair_attempts' => $repairAttempts,
            'repair_history' => $repairHistory,
            'driver' => $result->driver,
            'model' => $result->model,
            'processing_time_ms' => $totalProcessingTimeMs,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'estimated_cost_usd' => $estimatedCostUsd,
            'completed_at' => now(),
        ]);

        $job->refresh();

        $webhookEvent = $finalStatus === ExtractionStatus::NEEDS_REVIEW
            ? 'extraction.needs_review'
            : 'extraction.completed';

        $webhookDispatcher->dispatchJobEvent($webhookEvent, $job);
        $job->batch?->refreshStatus();
    }

    public function failed(?Throwable $exception): void
    {
        $job = ExtractionJob::find($this->extractionJobId);

        if ($job === null) {
            return;
        }

        $isSafeDomainError = $exception instanceof ExtractionException
            || $exception instanceof AiGuardrailException;

        if ($exception !== null && ! $isSafeDomainError) {
            Log::error('Extraction job failed with unexpected exception', [
                'job_id' => $job->id,
                'exception' => $exception,
            ]);
        }

        $publicMessage = match (true) {
            $isSafeDomainError => $exception->getMessage(),
            (bool) config('app.debug', false) && $exception !== null => $exception->getMessage(),
            default => 'Erro interno ao processar o documento - tente novamente ou consulte os logs',
        };

        $job->update([
            'status' => ExtractionStatus::FAILED,
            'error_message' => $publicMessage,
            'completed_at' => now(),
        ]);

        $job->refresh();
        app(WebhookDispatcher::class)->dispatchJobEvent('extraction.failed', $job);
        $job->batch?->refreshStatus();
    }
}
