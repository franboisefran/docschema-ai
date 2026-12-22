<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Services\WebhookDispatcher;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWebhookEndpointRequest;
use App\Http\Resources\WebhookDeliveryResource;
use App\Http\Resources\WebhookEndpointResource;
use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WebhookEndpointController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $endpoints = WebhookEndpoint::query()
            ->with('template:id,name,slug')
            ->withCount('deliveries')
            ->latest()
            ->get();

        return WebhookEndpointResource::collection($endpoints);
    }

    public function store(StoreWebhookEndpointRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $secret = isset($validated['secret']) && trim((string) $validated['secret']) !== ''
            ? trim((string) $validated['secret'])
            : 'whsec_'.bin2hex(random_bytes(24));

        $endpoint = WebhookEndpoint::create([
            'name' => $validated['name'],
            'url' => $validated['url'],
            'secret' => $secret,
            'events' => array_values(array_unique($validated['events'])),
            'extraction_template_id' => $validated['extraction_template_id'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $endpoint->load('template:id,name,slug');

        return (new WebhookEndpointResource($endpoint))
            ->additional(['meta' => ['signing_secret' => $secret]])
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        StoreWebhookEndpointRequest $request,
        WebhookEndpoint $webhook,
    ): WebhookEndpointResource {
        $validated = $request->validated();

        $updates = [
            'name' => $validated['name'],
            'url' => $validated['url'],
            'events' => array_values(array_unique($validated['events'])),
            'extraction_template_id' => $validated['extraction_template_id'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $webhook->is_active),
        ];

        if (isset($validated['secret']) && trim((string) $validated['secret']) !== '') {
            $updates['secret'] = trim((string) $validated['secret']);
        }

        $webhook->update($updates);
        $webhook->load('template:id,name,slug');

        return new WebhookEndpointResource($webhook);
    }

    public function destroy(WebhookEndpoint $webhook): JsonResponse
    {
        $webhook->delete();

        return response()->json(status: 204);
    }

    public function test(WebhookEndpoint $webhook, WebhookDispatcher $dispatcher): JsonResponse
    {
        $delivery = $dispatcher->dispatchTestEvent($webhook);

        return (new WebhookDeliveryResource($delivery))
            ->response()
            ->setStatusCode(202);
    }

    public function deliveries(WebhookEndpoint $webhook): AnonymousResourceCollection
    {
        $deliveries = $webhook->deliveries()
            ->limit(30)
            ->get();

        return WebhookDeliveryResource::collection($deliveries);
    }

    public function retryDelivery(WebhookDelivery $delivery): JsonResponse
    {
        $delivery->update([
            'status' => 'pending',
            'error_message' => null,
        ]);

        DeliverWebhook::dispatch($delivery->id);

        return (new WebhookDeliveryResource($delivery))
            ->response()
            ->setStatusCode(202);
    }
}
