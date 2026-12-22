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
        'original_filename',
        'stored_path',
        'file_size_bytes',
        'status',
        'schema_snapshot',
        'extracted_data',
        'reviewed_data',
        'driver',
        'model',
        'processing_time_ms',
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
            'status' => ExtractionStatus::class,
            'file_size_bytes' => 'integer',
            'processing_time_ms' => 'integer',
            'schema_snapshot' => 'array',
            'extracted_data' => 'array',
            'reviewed_data' => 'array',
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
