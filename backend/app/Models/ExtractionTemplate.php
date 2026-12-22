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
        'version',
        'validation_rules',
        'confidence_threshold',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'version' => 'integer',
            'validation_rules' => 'array',
            'confidence_threshold' => 'float',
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
     * @return HasMany<ExtractionTemplateVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ExtractionTemplateVersion::class)->orderByDesc('version');
    }

    public function recordVersion(?string $changeNote = null): ExtractionTemplateVersion
    {
        return $this->versions()->updateOrCreate(
            ['version' => $this->version ?? 1],
            [
                'fields' => $this->fields,
                'validation_rules' => $this->validation_rules ?? [],
                'confidence_threshold' => $this->confidence_threshold ?? 0.75,
                'change_note' => $changeNote,
            ],
        );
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
