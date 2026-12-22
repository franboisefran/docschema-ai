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
        return [
            'id' => $this->id,
            'extraction_template_id' => $this->extraction_template_id,
            'template_version' => $this->template_version ?? 1,
            'template' => $this->whenLoaded('template', fn () => [
                'id' => $this->template?->id,
                'name' => $this->template?->name,
                'slug' => $this->template?->slug,
                'version' => $this->template?->version ?? 1,
            ]),
            'original_filename' => $this->original_filename,
            'file_size_bytes' => $this->file_size_bytes,
            'status' => $this->status->value,
            'schema_snapshot' => $this->schema_snapshot,
            'validation_rules_snapshot' => $this->validation_rules_snapshot ?? [],
            'confidence_threshold_snapshot' => $this->confidence_threshold_snapshot ?? 0.75,
            'extracted_data' => $this->extracted_data,
            'validation_issues' => $this->validation_issues ?? [],
            'repair_attempts' => $this->repair_attempts ?? 0,
            'repair_history' => $this->repair_history ?? [],
            'reviewed_data' => $this->reviewed_data,
            'driver' => $this->driver,
            'model' => $this->model,
            'processing_time_ms' => $this->processing_time_ms,
            'error_message' => $this->error_message,
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
