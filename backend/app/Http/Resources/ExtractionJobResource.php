<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExtractionJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExtractionJob
 */
class ExtractionJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reviewDiff = $this->review_diff ?? [];

        return [
            'id' => $this->id,
            'extraction_template_id' => $this->extraction_template_id,
            'extraction_batch_id' => $this->extraction_batch_id,
            'template_version' => $this->template_version ?? 1,
            'template' => $this->whenLoaded('template', fn () => [
                'id' => $this->template?->id,
                'name' => $this->template?->name,
                'slug' => $this->template?->slug,
                'version' => $this->template?->version ?? 1,
            ]),
            'original_filename' => $this->original_filename,
            'file_size_bytes' => $this->file_size_bytes,
            'file_sha256' => $this->file_sha256,
            'reused_from_job_id' => $this->reused_from_job_id,
            'is_deduplicated' => $this->reused_from_job_id !== null,
            'status' => $this->status->value,
            'schema_snapshot' => $this->schema_snapshot,
            'validation_rules_snapshot' => $this->validation_rules_snapshot ?? [],
            'confidence_threshold_snapshot' => $this->confidence_threshold_snapshot ?? 0.75,
            'extracted_data' => $this->extracted_data,
            'validation_issues' => $this->validation_issues ?? [],
            'repair_attempts' => $this->repair_attempts ?? 0,
            'repair_history' => $this->repair_history ?? [],
            'reviewed_data' => $this->reviewed_data,
            'review_diff' => $reviewDiff,
            'review_diff_count' => is_array($reviewDiff) ? count($reviewDiff) : 0,
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'driver' => $this->driver,
            'model' => $this->model,
            'processing_time_ms' => $this->processing_time_ms,
            'prompt_tokens' => $this->prompt_tokens,
            'completion_tokens' => $this->completion_tokens,
            'total_tokens' => $this->total_tokens,
            'estimated_cost_usd' => $this->estimated_cost_usd,
            'error_message' => $this->error_message,
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
