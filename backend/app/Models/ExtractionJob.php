<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\Enums\ExtractionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtractionJob extends Model
{
    use HasUuids;

    protected $fillable = [
        'extraction_template_id',
        'extraction_batch_id',
        'template_version',
        'original_filename',
        'stored_path',
        'file_size_bytes',
        'file_sha256',
        'reused_from_job_id',
        'status',
        'schema_snapshot',
        'validation_rules_snapshot',
        'confidence_threshold_snapshot',
        'extracted_data',
        'validation_issues',
        'repair_attempts',
        'repair_history',
        'reviewed_data',
        'review_diff',
        'reviewed_at',
        'driver',
        'model',
        'processing_time_ms',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'estimated_cost_usd',
        'error_message',
        'started_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_version' => 'integer',
            'status' => ExtractionStatus::class,
            'file_size_bytes' => 'integer',
            'processing_time_ms' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'estimated_cost_usd' => 'float',
            'schema_snapshot' => 'array',
            'validation_rules_snapshot' => 'array',
            'confidence_threshold_snapshot' => 'float',
            'extracted_data' => 'array',
            'validation_issues' => 'array',
            'repair_attempts' => 'integer',
            'repair_history' => 'array',
            'reviewed_data' => 'array',
            'review_diff' => 'array',
            'reviewed_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ExtractionTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ExtractionTemplate::class, 'extraction_template_id');
    }

    /**
     * @return BelongsTo<ExtractionBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ExtractionBatch::class, 'extraction_batch_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reusedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reused_from_job_id');
    }

    /**
     * @return array<int, SchemaField>
     */
    public function snapshotFields(): array
    {
        return array_map(
            static fn (array $field): SchemaField => SchemaField::fromArray($field),
            $this->schema_snapshot ?? [],
        );
    }
}
