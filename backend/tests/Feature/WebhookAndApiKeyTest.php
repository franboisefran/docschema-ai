<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Services\WebhookDispatcher;
use App\Jobs\DeliverWebhook;
use App\Models\ExtractionTemplate;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookAndApiKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_signs_and_delivers_hmac_sha256_webhooks(): void
    {
        Queue::fake();

        $createResponse = $this->postJson('/api/webhooks', [
            'name' => 'ERP Webhook',
            'url' => 'https://erp.example.com/hooks/docschema',
            'events' => ['extraction.completed', 'webhook.test'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'ERP Webhook')
            ->assertJsonPath('data.is_active', true);

        $secret = (string) $createResponse->json('meta.signing_secret');
        $webhookId = (string) $createResponse->json('data.id');

        $this->assertStringStartsWith('whsec_', $secret);

        $testResponse = $this->postJson("/api/webhooks/{$webhookId}/test")
            ->assertAccepted()
            ->assertJsonPath('data.event', 'webhook.test')
            ->assertJsonPath('data.status', 'pending');

        $deliveryId = (string) $testResponse->json('data.id');

        Queue::assertPushed(
            DeliverWebhook::class,
            static fn (DeliverWebhook $queued): bool => $queued->webhookDeliveryId === $deliveryId,
        );

        Http::fake([
            'https://erp.example.com/*' => Http::response(['received' => true], 200),
        ]);

        (new DeliverWebhook($deliveryId))->handle();

        $delivery = WebhookDelivery::findOrFail($deliveryId);
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(200, $delivery->http_status);
        $this->assertNotNull($delivery->delivered_at);

        $dispatcher = new WebhookDispatcher;

        Http::assertSent(static function (Request $request) use ($secret, $delivery, $dispatcher): bool {
            $timestamp = (int) $request->header('X-DocSchema-Timestamp')[0];
            $receivedSignature = (string) $request->header('X-DocSchema-Signature')[0];
            $expectedSignature = 'sha256='.$dispatcher->signPayload($secret, $timestamp, $request->body());

            return $request->url() === 'https://erp.example.com/hooks/docschema'
                && $request->header('X-DocSchema-Event')[0] === 'webhook.test'
                && $request->header('X-DocSchema-Delivery')[0] === $delivery->id
                && hash_equals($expectedSignature, $receivedSignature);
        });

        $this->getJson("/api/webhooks/{$webhookId}/deliveries")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'delivered');

        $this->deleteJson("/api/webhooks/{$webhookId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('webhook_endpoints', ['id' => $webhookId]);
    }

    public function test_it_issues_sanctum_api_keys_and_protects_v1_integration_routes(): void
    {
        ExtractionTemplate::create([
            'name' => 'Template Integrado',
            'slug' => 'template-integrado',
            'version' => 1,
            'fields' => [
                ['name' => 'code', 'type' => 'string', 'description' => 'Código', 'required' => true, 'group' => null, 'options' => [], 'columns' => []],
            ],
        ]);

        $this->getJson('/api/v1/templates')
            ->assertUnauthorized();

        $created = $this->postJson('/api/api-keys', [
            'name' => 'ERP Produção',
            'expires_in_days' => 30,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'ERP Produção');

        $tokenId = (int) $created->json('data.id');
        $plainTextToken = (string) $created->json('meta.plain_text_token');

        $this->assertNotEmpty($plainTextToken);

        $this->withToken($plainTextToken)
            ->getJson('/api/v1/templates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'template-integrado');

        $this->getJson('/api/api-keys')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->deleteJson("/api/api-keys/{$tokenId}")
            ->assertNoContent();

        $this->app['auth']->forgetGuards();

        $this->withToken($plainTextToken)
            ->getJson('/api/v1/templates')
            ->assertUnauthorized();
    }
}
