<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookDelivery
 */
class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'webhook_endpoint_id' => $this->webhook_endpoint_id,
            'extraction_job_id' => $this->extraction_job_id,
            'extraction_batch_id' => $this->extraction_batch_id,
            'event' => $this->event,
            'status' => $this->status,
            'http_status' => $this->http_status,
            'attempts' => $this->attempts,
            'signature_header' => 'sha256='.$this->signature,
            'signature_timestamp' => $this->signature_timestamp,
            'response_body' => $this->response_body,
            'error_message' => $this->error_message,
            'delivered_at' => $this->delivered_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
