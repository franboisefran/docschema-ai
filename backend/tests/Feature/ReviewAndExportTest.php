<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Models\ExtractionBatch;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewAndExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_computes_diff_promotes_needs_review_to_completed_and_updates_metrics(): void
    {
        $template = $this->createTemplate();

        $job = ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => 'fatura_revisao.pdf',
            'stored_path' => 'extractions/fatura_revisao.pdf',
            'file_size_bytes' => 1024,
            'status' => ExtractionStatus::NEEDS_REVIEW,
            'schema_snapshot' => $template->fields,
            'extracted_data' => [
                'issuer_name' => ['name' => 'issuer_name', 'value' => 'Empresa A', 'confidence' => 0.95, 'warning' => null],
                'total_amount' => ['name' => 'total_amount', 'value' => 100.0, 'confidence' => 0.62, 'warning' => 'Valor ambíguo'],
                'tags' => ['name' => 'tags', 'value' => ['cloud'], 'confidence' => 0.90, 'warning' => null],
            ],
            'validation_issues' => [
                ['field' => 'total_amount', 'code' => 'low_confidence', 'message' => 'Baixa confiança', 'severity' => 'warning'],
            ],
            'completed_at' => now(),
        ]);

        $response = $this->patchJson("/api/extractions/{$job->id}/review", [
            'reviewed_data' => [
                'issuer_name' => 'Empresa A',
                'total_amount' => 125.5,
                'tags' => ['cloud', 'infra'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ExtractionStatus::COMPLETED->value)
            ->assertJsonPath('data.review_diff_count', 2);

        $diffByField = collect($response->json('data.review_diff'))->keyBy('field');
        $this->assertSame(125.5, $diffByField->get('total_amount')['human_value']);
        $this->assertSame(['cloud', 'infra'], $diffByField->get('tags')['human_value']);

        $this->assertNotNull($job->fresh()?->reviewed_at);

        $this->getJson('/api/metrics')
            ->assertOk()
            ->assertJsonPath('data.summary.reviewed_jobs', 1)
            ->assertJsonPath('data.summary.human_edited_fields_count', 2);
    }

    public function test_it_exports_a_batch_in_csv_and_json_preferring_reviewed_values(): void
    {
        $template = $this->createTemplate();

        $batch = ExtractionBatch::create([
            'name' => 'Lote Fiscal Dezembro',
            'extraction_template_id' => $template->id,
            'template_version' => 1,
            'total_files' => 1,
            'status' => 'completed',
        ]);

        ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'extraction_batch_id' => $batch->id,
            'original_filename' => 'nota_01.pdf',
            'stored_path' => 'extractions/nota_01.pdf',
            'file_size_bytes' => 512,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => $template->fields,
            'extracted_data' => [
                'issuer_name' => ['name' => 'issuer_name', 'value' => 'Original SA', 'confidence' => 0.95, 'warning' => null],
                'total_amount' => ['name' => 'total_amount', 'value' => 200.0, 'confidence' => 0.90, 'warning' => null],
                'tags' => ['name' => 'tags', 'value' => ['ti', 'saas'], 'confidence' => 0.90, 'warning' => null],
            ],
            'reviewed_data' => [
                'issuer_name' => 'Revisada SA',
                'total_amount' => 200.0,
                'tags' => ['ti', 'saas'],
            ],
            'reviewed_at' => now(),
            'completed_at' => now(),
        ]);

        $csvResponse = $this->get("/api/batches/{$batch->id}/export?format=csv");
        $csvResponse
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csvContent = (string) $csvResponse->getContent();
        $this->assertStringContainsString('issuer_name,total_amount,tags', $csvContent);
        $this->assertStringContainsString('Revisada SA', $csvContent);
        $this->assertStringContainsString('ti; saas', $csvContent);

        $jsonResponse = $this->get("/api/batches/{$batch->id}/export?format=json");
        $jsonResponse
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8');

        $decoded = json_decode((string) $jsonResponse->getContent(), true);
        $this->assertSame(1, $decoded['total_records']);
        $this->assertSame('Revisada SA', $decoded['records'][0]['fields']['issuer_name']);
    }

    private function createTemplate(): ExtractionTemplate
    {
        return ExtractionTemplate::create([
            'name' => 'Template Export',
            'slug' => 'template-export',
            'version' => 1,
            'fields' => [
                ['name' => 'issuer_name', 'type' => 'string', 'description' => 'Emissor', 'required' => true, 'group' => null, 'options' => [], 'columns' => []],
                ['name' => 'total_amount', 'type' => 'currency', 'description' => 'Total', 'required' => true, 'group' => null, 'options' => [], 'columns' => []],
                ['name' => 'tags', 'type' => 'string_list', 'description' => 'Tags', 'required' => false, 'group' => null, 'options' => [], 'columns' => []],
            ],
        ]);
    }
}
