<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExtractionJobTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_PDF_CONTENT = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

    public function test_it_uploads_a_pdf_persists_snapshot_and_dispatches_job(): void
    {
        Storage::fake('local');
        Queue::fake();

        $template = $this->createTemplate('Template Alpha', 'template-alpha');
        $file = UploadedFile::fake()->createWithContent('fixture_document.pdf', self::FAKE_PDF_CONTENT);

        $response = $this->postJson('/api/extractions', [
            'extraction_template_id' => $template->id,
            'file' => $file,
        ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.original_filename', 'fixture_document.pdf')
            ->assertJsonPath('data.status', ExtractionStatus::PENDING->value)
            ->assertJsonPath('data.schema_snapshot.0.name', 'sample_field');

        $job = ExtractionJob::findOrFail($response->json('data.id'));

        $this->assertTrue(Storage::disk('local')->exists($job->stored_path));

        Queue::assertPushed(
            ProcessDocumentExtraction::class,
            static fn (ProcessDocumentExtraction $queued): bool => $queued->extractionJobId === $job->id,
        );
    }

    public function test_it_rejects_non_pdf_uploads(): void
    {
        Storage::fake('local');
        Queue::fake();

        $template = $this->createTemplate('Template alpha', 'template-alpha');
        $file = UploadedFile::fake()->createWithContent('fixture_invalid.txt', 'plain text fixture content');

        $this->postJson('/api/extractions', [
            'extraction_template_id' => $template->id,
            'file' => $file,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        Queue::assertNothingPushed();
    }

    public function test_it_filters_extractions_by_status_template_and_search(): void
    {
        $templateA = $this->createTemplate('Template alpha', 'template-alpha');
        $templateB = $this->createTemplate('Template beta', 'template-beta');

        $this->createJob($templateA, [
            'original_filename' => 'fixture_alpha_01.pdf',
            'status' => ExtractionStatus::COMPLETED,
        ]);
        $this->createJob($templateA, [
            'original_filename' => 'fixture_alpha_02.pdf',
            'status' => ExtractionStatus::FAILED,
        ]);
        $this->createJob($templateB, [
            'original_filename' => 'fixture_beta_01.pdf',
            'status' => ExtractionStatus::COMPLETED,
        ]);

        $this->getJson("/api/extractions?status=completed&template_id={$templateA->id}&search=alpha_01")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.original_filename', 'fixture_alpha_01.pdf');
    }

    public function test_it_streams_the_stored_pdf_inline_and_returns_404_when_missing(): void
    {
        Storage::fake('local');

        $template = $this->createTemplate('Template alpha', 'template-alpha');
        Storage::disk('local')->put('extractions/fixture-stream.pdf', self::FAKE_PDF_CONTENT);

        $job = $this->createJob($template, [
            'original_filename' => 'DOCUMENTO_AÇÃO_01.pdf',
            'stored_path' => 'extractions/fixture-stream.pdf',
        ]);

        $response = $this->get("/api/extractions/{$job->id}/file");

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith(
            'inline;',
            (string) $response->headers->get('Content-Disposition'),
        );

        Storage::disk('local')->delete('extractions/fixture-stream.pdf');

        $this->get("/api/extractions/{$job->id}/file")
            ->assertNotFound();
    }

    public function test_it_saves_human_reviewed_data(): void
    {
        $template = $this->createTemplate('Template alpha', 'template-alpha');
        $job = $this->createJob($template, ['status' => ExtractionStatus::COMPLETED]);

        $this->patchJson("/api/extractions/{$job->id}/review", [
            'reviewed_data' => [
                'sample_field' => 'reviewed_fixture_value',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.reviewed_data.sample_field', 'reviewed_fixture_value');

        $this->assertSame('reviewed_fixture_value', $job->fresh()?->reviewed_data['sample_field']);
    }

    public function test_it_retries_a_failed_job_and_blocks_retry_when_processing(): void
    {
        Queue::fake();

        $template = $this->createTemplate('Template alpha', 'template-alpha');

        $failedJob = $this->createJob($template, [
            'status' => ExtractionStatus::FAILED,
            'error_message' => 'Simulated driver timeout',
        ]);

        $this->postJson("/api/extractions/{$failedJob->id}/retry")
            ->assertAccepted()
            ->assertJsonPath('data.status', ExtractionStatus::PENDING->value)
            ->assertJsonPath('data.error_message', null);

        Queue::assertPushed(
            ProcessDocumentExtraction::class,
            static fn (ProcessDocumentExtraction $queued): bool => $queued->extractionJobId === $failedJob->id,
        );

        $processingJob = $this->createJob($template, [
            'status' => ExtractionStatus::PROCESSING,
        ]);

        $this->postJson("/api/extractions/{$processingJob->id}/retry")
            ->assertStatus(409);
    }

    public function test_it_deletes_an_extraction_and_removes_its_pdf_from_storage(): void
    {
        Storage::fake('local');

        $template = $this->createTemplate('Template alpha', 'template-alpha');
        Storage::disk('local')->put('extractions/fixture-delete.pdf', self::FAKE_PDF_CONTENT);

        $job = $this->createJob($template, [
            'stored_path' => 'extractions/fixture-delete.pdf',
        ]);

        $this->deleteJson("/api/extractions/{$job->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('extraction_jobs', ['id' => $job->id]);
        $this->assertFalse(Storage::disk('local')->exists('extractions/fixture-delete.pdf'));
    }

    private function createTemplate(string $name, string $slug): ExtractionTemplate
    {
        return ExtractionTemplate::create([
            'name' => $name,
            'slug' => $slug,
            'description' => 'Fixture template',
            'fields' => [
                [
                    'name' => 'sample_field',
                    'type' => 'string',
                    'description' => 'Sample fixture field',
                    'required' => true,
                    'options' => [],
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createJob(ExtractionTemplate $template, array $overrides = []): ExtractionJob
    {
        return ExtractionJob::create(array_merge([
            'extraction_template_id' => $template->id,
            'original_filename' => 'fixture_base.pdf',
            'stored_path' => 'extractions/fixture-base.pdf',
            'file_size_bytes' => 1024,
            'status' => ExtractionStatus::PENDING,
            'schema_snapshot' => $template->fields,
        ], $overrides));
    }
}
