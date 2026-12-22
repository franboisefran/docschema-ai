<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExtractionTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExtractionTemplate
 */
class ExtractionTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'version' => $this->version ?? 1,
            'confidence_threshold' => $this->confidence_threshold ?? 0.75,
            'validation_rules' => $this->validation_rules ?? [],
            'fields' => $this->fields,
            'fields_count' => is_array($this->fields) ? count($this->fields) : 0,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
