<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Extraction\Services\WebhookDispatcher;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function __construct(
        public readonly string $webhookDeliveryId,
    ) {}

    public function handle(?WebhookDispatcher $dispatcher = null): void
    {
        $dispatcher ??= new WebhookDispatcher;

        $delivery = WebhookDelivery::query()
            ->with('endpoint')
            ->find($this->webhookDeliveryId);

        if ($delivery === null || $delivery->endpoint === null) {
            return;
        }

        $endpoint = $delivery->endpoint;
        $jsonBody = $dispatcher->serializePayload($delivery->payload ?? []);
        $attempts = $delivery->attempts + 1;

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'DocSchema-AI-Webhook/1.0',
                    'X-DocSchema-Event' => $delivery->event,
                    'X-DocSchema-Delivery' => $delivery->id,
                    'X-DocSchema-Timestamp' => (string) $delivery->signature_timestamp,
                    'X-DocSchema-Signature' => 'sha256='.$delivery->signature,
                ])
                ->withBody($jsonBody, 'application/json')
                ->post($endpoint->url);

            $truncatedBody = mb_substr($response->body(), 0, 2000);

            if ($response->successful()) {
                $delivery->update([
                    'status' => 'delivered',
                    'http_status' => $response->status(),
                    'response_body' => $truncatedBody,
                    'attempts' => $attempts,
                    'error_message' => null,
                    'delivered_at' => now(),
                ]);

                return;
            }

            $delivery->update([
                'status' => 'failed',
                'http_status' => $response->status(),
                'response_body' => $truncatedBody,
                'attempts' => $attempts,
                'error_message' => "Webhook endpoint responded with HTTP {$response->status()}.",
            ]);

            if ($attempts < $this->tries) {
                $this->release($this->backoff()[$attempts - 1] ?? 15);
            }
        } catch (Throwable $e) {
            $delivery->update([
                'status' => 'failed',
                'attempts' => $attempts,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
