<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExtractionBatchTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_A = "%PDF-1.4\n% Fixture A\n%%EOF";

    private const PDF_B = "%PDF-1.4\n% Fixture B\n%%EOF";

    public function test_it_deduplicates_identical_pdf_uploads_unless_force_reprocess_is_set(): void
    {
        Storage::fake('local');
        Queue::fake();

        $template = $this->createTemplate();
        $sha = hash('sha256', self::PDF_A);

        Storage::disk('local')->put('extractions/original.pdf', self::PDF_A);

        $existing = ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'template_version' => 1,
            'original_filename' => 'original.pdf',
            'stored_path' => 'extractions/original.pdf',
            'file_size_bytes' => strlen(self::PDF_A),
            'file_sha256' => $sha,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => $template->fields,
            'extracted_data' => [
                'sample_field' => ['name' => 'sample_field', 'value' => 'cached_value', 'confidence' => 0.99, 'warning' => null],
            ],
            'validation_issues' => [],
            'driver' => 'gemini',
            'model' => 'gemini-3.5-flash-lite',
            'processing_time_ms' => 350,
            'total_tokens' => 400,
            'completed_at' => now(),
        ]);

        $duplicateFile = UploadedFile::fake()->createWithContent('copy_of_original.pdf', self::PDF_A);

        $this->postJson('/api/extractions', [
            'extraction_template_id' => $template->id,
            'file' => $duplicateFile,
        ])
            ->assertOk()
            ->assertJsonPath('meta.deduplicated', true)
            ->assertJsonPath('data.is_deduplicated', true)
            ->assertJsonPath('data.reused_from_job_id', $existing->id)
            ->assertJsonPath('data.extracted_data.sample_field.value', 'cached_value')
            ->assertJsonPath('data.total_tokens', 0);

        Queue::assertNothingPushed();

        $forcedFile = UploadedFile::fake()->createWithContent('forced_original.pdf', self::PDF_A);

        $this->postJson('/api/extractions', [
            'extraction_template_id' => $template->id,
            'file' => $forcedFile,
            'force_reprocess' => true,
        ])
            ->assertAccepted()
            ->assertJsonPath('meta.deduplicated', false)
            ->assertJsonPath('data.is_deduplicated', false)
            ->assertJsonPath('data.status', ExtractionStatus::PENDING->value);

        Queue::assertPushed(ProcessDocumentExtraction::class, 1);
    }

    public function test_it_creates_a_batch_dispatches_new_jobs_and_reuses_cached_ones(): void
    {
        Storage::fake('local');
        Bus::fake();

        $template = $this->createTemplate();
        $shaA = hash('sha256', self::PDF_A);

        Storage::disk('local')->put('extractions/already-done.pdf', self::PDF_A);

        ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'template_version' => 1,
            'original_filename' => 'already-done.pdf',
            'stored_path' => 'extractions/already-done.pdf',
            'file_size_bytes' => strlen(self::PDF_A),
            'file_sha256' => $shaA,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => $template->fields,
            'extracted_data' => [
                'sample_field' => ['name' => 'sample_field', 'value' => 'done', 'confidence' => 0.95, 'warning' => null],
            ],
            'completed_at' => now(),
        ]);

        $response = $this->postJson('/api/batches', [
            'extraction_template_id' => $template->id,
            'name' => 'Lote de Dezembro',
            'files' => [
                UploadedFile::fake()->createWithContent('doc_cached.pdf', self::PDF_A),
                UploadedFile::fake()->createWithContent('doc_fresh.pdf', self::PDF_B),
            ],
        ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.name', 'Lote de Dezembro')
            ->assertJsonPath('data.total_files', 2)
            ->assertJsonPath('data.deduplicated_files', 1)
            ->assertJsonPath('data.finished_files', 1)
            ->assertJsonPath('data.progress_percent', 50);

        Bus::assertBatched(static fn (PendingBatch $batch): bool => $batch->jobs->count() === 1);

        $batchId = (string) $response->json('data.id');

        $this->getJson("/api/batches/{$batchId}")
            ->assertOk()
            ->assertJsonPath('data.id', $batchId)
            ->assertJsonCount(2, 'data.jobs');

        $this->getJson('/api/batches')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    private function createTemplate(): ExtractionTemplate
    {
        return ExtractionTemplate::create([
            'name' => 'Template Lote',
            'slug' => 'template-lote',
            'version' => 1,
            'fields' => [
                [
                    'name' => 'sample_field',
                    'type' => 'string',
                    'description' => 'Sample field',
                    'required' => true,
                    'group' => null,
                    'options' => [],
                    'columns' => [],
                ],
            ],
        ]);
    }
}
