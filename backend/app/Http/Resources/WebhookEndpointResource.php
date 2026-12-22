<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookEndpoint
 */
class WebhookEndpointResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $secret = (string) $this->secret;
        $secretPreview = strlen($secret) > 12
            ? substr($secret, 0, 8).'••••'.substr($secret, -4)
            : '••••••••';

        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'secret_preview' => $secretPreview,
            'events' => $this->events ?? [],
            'extraction_template_id' => $this->extraction_template_id,
            'template' => $this->whenLoaded('template', fn () => $this->template ? [
                'id' => $this->template->id,
                'name' => $this->template->name,
                'slug' => $this->template->slug,
            ] : null),
            'is_active' => $this->is_active,
            'deliveries_count' => $this->whenCounted('deliveries'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
