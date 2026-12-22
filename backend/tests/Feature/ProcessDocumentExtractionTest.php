<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Contracts\AiExtractorDriver;
use App\Domain\Extraction\DTOs\ExtractedField;
use App\Domain\Extraction\DTOs\ExtractionResult;
use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Services\PdfTextExtractor;
use App\Jobs\ProcessDocumentExtraction;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProcessDocumentExtractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_processes_a_job_and_persists_extracted_data(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('extractions/fixture-worker.pdf', '%PDF-1.4');

        $template = ExtractionTemplate::create([
            'name' => 'Template alpha',
            'slug' => 'template-alpha',
            'description' => 'Worker fixture template',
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

        $job = ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => 'fixture_worker.pdf',
            'stored_path' => 'extractions/fixture-worker.pdf',
            'file_size_bytes' => 512,
            'status' => ExtractionStatus::PENDING,
            'schema_snapshot' => $template->fields,
        ]);

        $pdfExtractor = $this->mock(PdfTextExtractor::class);
        $pdfExtractor
            ->shouldReceive('extract')
            ->once()
            ->with(Storage::disk('local')->path('extractions/fixture-worker.pdf'))
            ->andReturn('Sample PDF text payload for extraction test');

        $fakeDriver = new class implements AiExtractorDriver
        {
            /**
             * @param  array<int, SchemaField>  $fields
             */
            public function extract(string $documentText, array $fields): ExtractionResult
            {
                return new ExtractionResult(
                    fields: [
                        'sample_field' => new ExtractedField(
                            name: 'sample_field',
                            value: 'extracted_fixture_value',
                            confidence: 0.98,
                        ),
                    ],
                    driver: 'fake-driver',
                    model: 'test-model-v1',
                    processingTimeMs: 420,
                );
            }

            public function driverName(): string
            {
                return 'fake-driver';
            }
        };

        (new ProcessDocumentExtraction($job->id))->handle($pdfExtractor, $fakeDriver);

        $job->refresh();

        $this->assertSame(ExtractionStatus::COMPLETED, $job->status);
        $this->assertSame('extracted_fixture_value', $job->extracted_data['sample_field']['value']);
        $this->assertSame(0.98, $job->extracted_data['sample_field']['confidence']);
        $this->assertSame('fake-driver', $job->driver);
        $this->assertSame('test-model-v1', $job->model);
        $this->assertSame(420, $job->processing_time_ms);
        $this->assertNotNull($job->started_at);
        $this->assertNotNull($job->completed_at);
    }

    public function test_it_marks_job_as_failed_when_failed_hook_is_called(): void
    {
        $template = ExtractionTemplate::create([
            'name' => 'Template beta',
            'slug' => 'template-beta',
            'description' => null,
            'fields' => [
                [
                    'name' => 'numeric_field',
                    'type' => 'number',
                    'description' => 'Numeric fixture field',
                    'required' => true,
                    'options' => [],
                ],
            ],
        ]);

        $job = ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => 'fixture_failed.pdf',
            'stored_path' => 'extractions/fixture-failed.pdf',
            'file_size_bytes' => 256,
            'status' => ExtractionStatus::PROCESSING,
            'schema_snapshot' => $template->fields,
        ]);

        (new ProcessDocumentExtraction($job->id))->failed(new RuntimeException('Simulated provider rate limit'));

        $job->refresh();

        $this->assertSame(ExtractionStatus::FAILED, $job->status);
        $this->assertSame('Simulated provider rate limit', $job->error_message);
        $this->assertNotNull($job->completed_at);
    }
}
