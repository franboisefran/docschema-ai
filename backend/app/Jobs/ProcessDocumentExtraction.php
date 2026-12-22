<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Extraction\Contracts\AiExtractorDriver;
use App\Domain\Extraction\Enums\ExtractionStatus;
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

    public function handle(PdfTextExtractor $pdfExtractor, AiExtractorDriver $driver): void
    {
        $job = ExtractionJob::find($this->extractionJobId);

        if ($job === null) {
            return;
        }

        $job->update([
            'status' => ExtractionStatus::PROCESSING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        $absolutePath = Storage::disk('local')->path($job->stored_path);
        $text = $pdfExtractor->extract($absolutePath);
        $result = $driver->extract($text, $job->snapshotFields());

        $job->update([
            'status' => ExtractionStatus::COMPLETED,
            'extracted_data' => $result->fieldsToArray(),
            'driver' => $result->driver,
            'model' => $result->model,
            'processing_time_ms' => $result->processingTimeMs,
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
