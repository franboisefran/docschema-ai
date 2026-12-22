<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Jobs\DeliverWebhook;
use App\Models\ExtractionBatch;
use App\Models\ExtractionJob;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;

final class WebhookDispatcher
{
    public function signPayload(string $secret, int $timestamp, string $jsonPayload): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$jsonPayload}", $secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function serializePayload(array $payload): string
    {
        return json_encode(
            $this->canonicalize($payload),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ) ?: '{}';
    }

    public function dispatchJobEvent(string $event, ExtractionJob $job): int
    {
        $endpoints = WebhookEndpoint::query()
            ->where('is_active', true)
            ->where(static function ($query) use ($job): void {
                $query->whereNull('extraction_template_id');

                if ($job->extraction_template_id !== null) {
                    $query->orWhere('extraction_template_id', $job->extraction_template_id);
                }
            })
            ->get();

        $job->loadMissing('template');

        $payload = [
            'event' => $event,
            'occurred_at' => now()->toISOString(),
            'data' => [
                'job_id' => $job->id,
                'batch_id' => $job->extraction_batch_id,
                'template_id' => $job->extraction_template_id,
                'template_slug' => $job->template?->slug,
                'template_version' => $job->template_version ?? 1,
                'original_filename' => $job->original_filename,
                'status' => $job->status->value,
                'is_deduplicated' => $job->reused_from_job_id !== null,
                'repair_attempts' => $job->repair_attempts ?? 0,
                'validation_issues_count' => is_array($job->validation_issues) ? count($job->validation_issues) : 0,
                'extracted_data' => $job->extracted_data,
                'reviewed_data' => $job->reviewed_data,
                'review_diff' => $job->review_diff ?? [],
                'error_message' => $job->error_message,
                'completed_at' => $job->completed_at?->toISOString(),
                'reviewed_at' => $job->reviewed_at?->toISOString(),
            ],
        ];

        $dispatched = 0;

        foreach ($endpoints as $endpoint) {
            if (! $endpoint->subscribesTo($event)) {
                continue;
            }

            $this->enqueueDelivery(
                endpoint: $endpoint,
                event: $event,
                payload: $payload,
                jobId: $job->id,
                batchId: $job->extraction_batch_id,
            );
            $dispatched++;
        }

        return $dispatched;
    }

    public function dispatchBatchCompleted(ExtractionBatch $batch): int
    {
        $event = 'batch.completed';

        $endpoints = WebhookEndpoint::query()
            ->where('is_active', true)
            ->where(static function ($query) use ($batch): void {
                $query->whereNull('extraction_template_id');

                if ($batch->extraction_template_id !== null) {
                    $query->orWhere('extraction_template_id', $batch->extraction_template_id);
                }
            })
            ->get();

        $batch->loadMissing('template');

        $payload = [
            'event' => $event,
            'occurred_at' => now()->toISOString(),
            'data' => [
                'batch_id' => $batch->id,
                'name' => $batch->name,
                'template_id' => $batch->extraction_template_id,
                'template_slug' => $batch->template?->slug,
                'template_version' => $batch->template_version,
                'total_files' => $batch->total_files,
                'status' => $batch->status,
                'finished_at' => $batch->finished_at?->toISOString(),
            ],
        ];

        $dispatched = 0;

        foreach ($endpoints as $endpoint) {
            if (! $endpoint->subscribesTo($event)) {
                continue;
            }

            $this->enqueueDelivery(
                endpoint: $endpoint,
                event: $event,
                payload: $payload,
                batchId: $batch->id,
            );
            $dispatched++;
        }

        return $dispatched;
    }

    public function dispatchTestEvent(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $payload = [
            'event' => 'webhook.test',
            'occurred_at' => now()->toISOString(),
            'data' => [
                'webhook_id' => $endpoint->id,
                'message' => 'Evento de teste assinado com HMAC-SHA256 pelo DocSchema AI.',
            ],
        ];

        return $this->enqueueDelivery(
            endpoint: $endpoint,
            event: 'webhook.test',
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function enqueueDelivery(
        WebhookEndpoint $endpoint,
        string $event,
        array $payload,
        ?string $jobId = null,
        ?string $batchId = null,
    ): WebhookDelivery {
        $timestamp = now()->timestamp;
        $jsonPayload = $this->serializePayload($payload);
        $signature = $this->signPayload($endpoint->secret, $timestamp, $jsonPayload);

        $delivery = WebhookDelivery::create([
            'webhook_endpoint_id' => $endpoint->id,
            'extraction_job_id' => $jobId,
            'extraction_batch_id' => $batchId,
            'event' => $event,
            'payload' => $payload,
            'signature' => $signature,
            'signature_timestamp' => $timestamp,
            'status' => 'pending',
        ]);

        DeliverWebhook::dispatch($delivery->id);

        return $delivery;
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
