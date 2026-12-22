<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Extraction\Contracts\AiExtractorDriver;
use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\Enums\FieldType;
use App\Domain\Extraction\Services\PdfTextExtractor;
use Illuminate\Console\Command;
use Throwable;

final class ExtractPdfCommand extends Command
{
    protected $signature = 'docschema:extract {path : Path to a local PDF file}';

    protected $description = 'Test the PDF + AI structured extraction pipeline against a local PDF file';

    public function handle(PdfTextExtractor $pdfExtractor, AiExtractorDriver $driver): int
    {
        $path = (string) $this->argument('path');

        $fields = [
            new SchemaField('document_title', FieldType::STRING, 'Main title or subject of the document'),
            new SchemaField('issuer_or_author', FieldType::STRING, 'Person, company, or institution that issued the document'),
            new SchemaField('document_date', FieldType::DATE, 'Main issue or reference date of the document'),
            new SchemaField('document_type', FieldType::ENUM, 'Category of the document', true, ['invoice', 'resume', 'contract', 'notice', 'report', 'other']),
            new SchemaField('summary', FieldType::STRING, 'Short 1-2 sentence summary of the document content'),
        ];

        $this->info("Extracting text from: {$path}");

        try {
            $text = $pdfExtractor->extract($path);
            $this->line('Characters extracted: '.mb_strlen($text));

            $this->info("Sending to AI driver [{$driver->driverName()}]...");
            $result = $driver->extract($text, $fields);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($result->fields as $field) {
            $rows[] = [
                $field->name,
                is_scalar($field->value) ? (string) $field->value : ($field->value === null ? '(null)' : json_encode($field->value)),
                number_format($field->confidence * 100, 0).'%',
                $field->warning ?? '—',
            ];
        }

        $this->table(['Field', 'Value', 'Confidence', 'Warning'], $rows);
        $this->info("Done in {$result->processingTimeMs}ms using {$result->driver} ({$result->model}).");

        return self::SUCCESS;
    }
}
