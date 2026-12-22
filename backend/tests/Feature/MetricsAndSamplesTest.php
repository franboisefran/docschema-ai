<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Database\Seeders\ExtractionTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MetricsAndSamplesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_telemetry_metrics_and_top_validation_issues(): void
    {
        $template = ExtractionTemplate::create([
            'name' => 'Fatura Métricas',
            'slug' => 'fatura-metricas',
            'version' => 1,
            'fields' => [
                ['name' => 'issuer_document', 'type' => 'cpf_cnpj', 'description' => 'CNPJ', 'required' => true, 'group' => null, 'options' => [], 'columns' => []],
            ],
        ]);

        ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => 'ok.pdf',
            'stored_path' => 'extractions/ok.pdf',
            'file_size_bytes' => 1000,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => $template->fields,
            'extracted_data' => ['issuer_document' => ['name' => 'issuer_document', 'value' => '11222333000181', 'confidence' => 0.99, 'warning' => null]],
            'validation_issues' => [],
            'repair_attempts' => 0,
            'processing_time_ms' => 400,
            'prompt_tokens' => 1000,
            'completion_tokens' => 200,
            'total_tokens' => 1200,
            'estimated_cost_usd' => 0.00018,
            'completed_at' => now(),
        ]);

        ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => 'repaired.pdf',
            'stored_path' => 'extractions/repaired.pdf',
            'file_size_bytes' => 1000,
            'status' => ExtractionStatus::NEEDS_REVIEW,
            'schema_snapshot' => $template->fields,
            'extracted_data' => ['issuer_document' => ['name' => 'issuer_document', 'value' => '11222333000100', 'confidence' => 0.65, 'warning' => null]],
            'validation_issues' => [
                ['field' => 'issuer_document', 'code' => 'invalid_cpf_cnpj', 'message' => 'Inválido', 'severity' => 'error'],
            ],
            'repair_attempts' => 2,
            'processing_time_ms' => 800,
            'prompt_tokens' => 2000,
            'completion_tokens' => 300,
            'total_tokens' => 2300,
            'estimated_cost_usd' => 0.00032,
            'completed_at' => now(),
        ]);

        $this->getJson('/api/metrics')
            ->assertOk()
            ->assertJsonPath('data.summary.total_jobs', 2)
            ->assertJsonPath('data.summary.completed_jobs', 1)
            ->assertJsonPath('data.summary.needs_review_jobs', 1)
            ->assertJsonPath('data.summary.first_pass_accuracy_rate', 50)
            ->assertJsonPath('data.summary.avg_processing_time_ms', 600)
            ->assertJsonPath('data.summary.total_tokens', 3500)
            ->assertJsonPath('data.by_template.0.template_slug', 'fatura-metricas')
            ->assertJsonPath('data.top_validation_issues.0.code', 'invalid_cpf_cnpj');
    }

    public function test_it_lists_and_extracts_built_in_sample_documents(): void
    {
        Storage::fake('local');
        Queue::fake();

        $this->seed(ExtractionTemplateSeeder::class);

        $this->getJson('/api/samples')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.available', true);

        $this->postJson('/api/samples/invoice-sample/extract')
            ->assertAccepted()
            ->assertJsonPath('meta.sample_slug', 'invoice-sample')
            ->assertJsonPath('data.original_filename', 'amostra_fatura_cloud_2026.pdf')
            ->assertJsonPath('data.status', ExtractionStatus::PENDING->value);

        Queue::assertPushed(ProcessDocumentExtraction::class, 1);

        $this->postJson('/api/samples/unknown-sample/extract')
            ->assertNotFound();
    }
}
