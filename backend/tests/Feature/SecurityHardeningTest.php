<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Exceptions\AiGuardrailException;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionBatch;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_blocks_ssrf_urls_on_webhook_creation(): void
    {
        $dangerousUrls = [
            'http://127.0.0.1:8000/internal',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.5/hook',
            'http://192.168.1.10/hook',
            'http://[::1]/hook',
            'http://[::ffff:127.0.0.1]/hook',
            'http://localhost:8000/hook',
            'http://redis:6379/',
            'http://postgres:5432/',
            'https://user:pass@example.com/hook',
        ];

        foreach ($dangerousUrls as $url) {
            $this->postJson('/api/webhooks', [
                'name' => 'Malicious Hook',
                'url' => $url,
                'events' => ['extraction.completed'],
            ])->assertUnprocessable();
        }
    }

    public function test_it_encrypts_webhook_secret_at_rest_in_database(): void
    {
        $response = $this->postJson('/api/webhooks', [
            'name' => 'Encrypted Hook',
            'url' => 'https://erp.example.com/webhook',
            'events' => ['extraction.completed'],
        ])->assertCreated();

        $webhookId = (string) $response->json('data.id');
        $plainSecret = (string) $response->json('meta.signing_secret');

        $rawDbValue = (string) DB::table('webhook_endpoints')
            ->where('id', $webhookId)
            ->value('secret');

        $this->assertNotSame($plainSecret, $rawDbValue);
        $this->assertStringNotContainsString($plainSecret, $rawDbValue);
    }

    public function test_it_neutralizes_csv_formula_injection_on_batch_export(): void
    {
        $template = ExtractionTemplate::create([
            'name' => 'Template CSV Seguro',
            'slug' => 'template-csv-seguro',
            'version' => 1,
            'fields' => [
                ['name' => 'vendor', 'type' => 'string', 'description' => 'Fornecedor', 'required' => true, 'group' => null, 'options' => [], 'columns' => []],
                ['name' => 'balance', 'type' => 'currency', 'description' => 'Saldo', 'required' => false, 'group' => null, 'options' => [], 'columns' => []],
            ],
        ]);

        $batch = ExtractionBatch::create([
            'name' => 'Lote CSV Seguro',
            'extraction_template_id' => $template->id,
            'template_version' => 1,
            'total_files' => 1,
            'status' => 'completed',
        ]);

        ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'extraction_batch_id' => $batch->id,
            'original_filename' => 'malicioso.pdf',
            'stored_path' => 'extractions/malicioso.pdf',
            'file_size_bytes' => 500,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => $template->fields,
            'extracted_data' => [
                'vendor' => ['name' => 'vendor', 'value' => '=HYPERLINK("http://evil.test","clique")', 'confidence' => 0.9, 'warning' => null],
                'balance' => ['name' => 'balance', 'value' => -150.5, 'confidence' => 0.9, 'warning' => null],
            ],
            'completed_at' => now(),
        ]);

        $csv = (string) $this->get("/api/batches/{$batch->id}/export?format=csv")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("'=HYPERLINK(", $csv);
        $this->assertStringContainsString('-150.5', $csv);
    }

    public function test_it_serves_pdf_with_security_headers(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('extractions/seguro.pdf', "%PDF-1.4\n%%EOF");

        $job = ExtractionJob::create([
            'original_filename' => 'seguro.pdf',
            'stored_path' => 'extractions/seguro.pdf',
            'file_size_bytes' => 16,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => [],
        ]);

        $this->get("/api/extractions/{$job->id}/file")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'none'");
    }

    public function test_it_hides_internal_exception_details_when_app_debug_is_false(): void
    {
        config()->set('app.debug', false);

        $job = ExtractionJob::create([
            'original_filename' => 'erro.pdf',
            'stored_path' => 'extractions/erro.pdf',
            'file_size_bytes' => 16,
            'status' => ExtractionStatus::PROCESSING,
            'schema_snapshot' => [],
        ]);

        (new ProcessDocumentExtraction($job->id))->failed(
            new RuntimeException('SQLSTATE[42P01]: Undefined table: secret_internal_table'),
        );

        $job->refresh();
        $this->assertStringNotContainsString('SQLSTATE', (string) $job->error_message);

        // Exceções de domínio continuam legíveis para o usuário
        (new ProcessDocumentExtraction($job->id))->failed(
            AiGuardrailException::dailyBudgetExceeded(1.25, 1.00),
        );

        $job->refresh();
        $this->assertStringContainsString('Limite diário de orçamento', (string) $job->error_message);
    }

    public function test_it_applies_security_headers_and_responds_on_healthcheck(): void
    {
        $this->get('/up')->assertOk();

        $this->getJson('/api/health')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_it_applies_rate_limit_headers_on_integration_endpoints(): void
    {
        $this->postJson('/api/api-keys', [
            'name' => 'Chave CI',
        ])
            ->assertCreated()
            ->assertHeader('X-RateLimit-Limit', '30');
    }

    public function test_it_returns_401_json_for_unauthenticated_v1_requests_without_json_accept_header(): void
    {
        $this->get('/api/v1/templates')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }
}
