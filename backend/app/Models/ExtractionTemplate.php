<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Extraction\DTOs\SchemaField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExtractionTemplate extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'fields',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
        ];
    }

    /**
     * @return HasMany<ExtractionJob, $this>
     */
    public function extractionJobs(): HasMany
    {
        return $this->hasMany(ExtractionJob::class);
    }

    /**
     * @return array<int, SchemaField>
     */
    public function toSchemaFields(): array
    {
        return array_map(
            static fn (array $field): SchemaField => SchemaField::fromArray($field),
            $this->fields ?? [],
        );
    }
}
