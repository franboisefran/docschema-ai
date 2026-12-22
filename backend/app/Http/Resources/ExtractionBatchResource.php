<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Models\ExtractionBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExtractionBatch
 */
class ExtractionBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $jobs = $this->relationLoaded('jobs')
            ? $this->jobs
            : $this->jobs()->get(['status', 'reused_from_job_id']);

        $counts = [
            'pending' => 0,
            'processing' => 0,
            'completed' => 0,
            'needs_review' => 0,
            'failed' => 0,
        ];
        $deduplicatedCount = 0;

        foreach ($jobs as $job) {
            $statusKey = $job->status instanceof ExtractionStatus
                ? $job->status->value
                : (string) $job->status;

            if (array_key_exists($statusKey, $counts)) {
                $counts[$statusKey]++;
            }

            if ($job->reused_from_job_id !== null) {
                $deduplicatedCount++;
            }
        }

        $total = max($this->total_files, $jobs->count());
        $finished = $counts['completed'] + $counts['needs_review'] + $counts['failed'];
        $progressPercent = $total > 0 ? (int) round(($finished / $total) * 100) : 0;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'extraction_template_id' => $this->extraction_template_id,
            'template_version' => $this->template_version,
            'template' => $this->whenLoaded('template', fn () => [
                'id' => $this->template?->id,
                'name' => $this->template?->name,
                'slug' => $this->template?->slug,
            ]),
            'laravel_batch_id' => $this->laravel_batch_id,
            'status' => $this->status,
            'total_files' => $total,
            'finished_files' => $finished,
            'deduplicated_files' => $deduplicatedCount,
            'progress_percent' => $progressPercent,
            'counts' => $counts,
            'jobs' => $this->whenLoaded('jobs', fn () => ExtractionJobResource::collection($this->jobs)),
            'finished_at' => $this->finished_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
