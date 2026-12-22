<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\DTOs\ExtractedField;
use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\DTOs\TableColumn;
use App\Domain\Extraction\Enums\FieldType;
use App\Domain\Extraction\Enums\IssueSeverity;
use App\Domain\Extraction\Services\ExtractionValidator;
use PHPUnit\Framework\TestCase;

class ExtractionValidatorTest extends TestCase
{
    public function test_it_passes_valid_structured_extraction_without_issues(): void
    {
        $validator = new ExtractionValidator;

        $schema = [
            new SchemaField('issuer_document', FieldType::CPF_CNPJ, required: true),
            new SchemaField('issue_date', FieldType::DATE, required: true),
            new SchemaField('due_date', FieldType::DATE, required: true),
            new SchemaField('subtotal_amount', FieldType::CURRENCY, required: true),
            new SchemaField('tags', FieldType::STRING_LIST, required: false),
            new SchemaField('line_items', FieldType::TABLE, required: true, columns: [
                new TableColumn('description', FieldType::STRING, required: true),
                new TableColumn('subtotal', FieldType::CURRENCY, required: true),
            ]),
        ];

        $extracted = [
            'issuer_document' => new ExtractedField('issuer_document', '11.222.333/0001-81', 0.96),
            'issue_date' => new ExtractedField('issue_date', '2026-12-01', 0.99),
            'due_date' => new ExtractedField('due_date', '2026-12-15', 0.95),
            'subtotal_amount' => new ExtractedField('subtotal_amount', 350.00, 0.94),
            'tags' => new ExtractedField('tags', ['serviço', 'mensal'], 0.88),
            'line_items' => new ExtractedField('line_items', [
                ['description' => 'Item A', 'subtotal' => 200.00],
                ['description' => 'Item B', 'subtotal' => 150.00],
            ], 0.91),
        ];

        $rules = [
            ['type' => 'date_gte', 'field' => 'due_date', 'after_or_equal' => 'issue_date'],
            ['type' => 'table_sum_matches', 'table' => 'line_items', 'column' => 'subtotal', 'target' => 'subtotal_amount', 'tolerance' => 0.05],
        ];

        $issues = $validator->validate($extracted, $schema, $rules, 0.75);

        $this->assertSame([], $issues);
        $this->assertFalse($validator->hasErrors($issues));
    }

    public function test_it_detects_semantic_table_and_cross_field_errors(): void
    {
        $validator = new ExtractionValidator;

        $schema = [
            new SchemaField('issuer_document', FieldType::CPF_CNPJ, required: true),
            new SchemaField('contact_email', FieldType::EMAIL, required: false),
            new SchemaField('issue_date', FieldType::DATE, required: true),
            new SchemaField('due_date', FieldType::DATE, required: true),
            new SchemaField('discount_amount', FieldType::CURRENCY, required: false),
            new SchemaField('total_amount', FieldType::CURRENCY, required: true),
            new SchemaField('line_items', FieldType::TABLE, required: true, columns: [
                new TableColumn('description', FieldType::STRING, required: true),
                new TableColumn('subtotal', FieldType::CURRENCY, required: true),
            ]),
        ];

        $extracted = [
            'issuer_document' => new ExtractedField('issuer_document', '11.222.333/0001-00', 0.95),
            'contact_email' => new ExtractedField('contact_email', 'email-invalido', 0.60),
            'issue_date' => new ExtractedField('issue_date', '2026-12-20', 0.95),
            'due_date' => new ExtractedField('due_date', '2026-12-10', 0.95),
            'discount_amount' => new ExtractedField('discount_amount', 500.00, 0.90),
            'total_amount' => new ExtractedField('total_amount', 250.00, 0.90),
            'line_items' => new ExtractedField('line_items', [
                ['description' => '', 'subtotal' => 100.00],
            ], 0.90),
        ];

        $rules = [
            ['type' => 'date_gte', 'field' => 'due_date', 'after_or_equal' => 'issue_date'],
            ['type' => 'number_lte', 'field' => 'discount_amount', 'max_field' => 'total_amount'],
            ['type' => 'table_sum_matches', 'table' => 'line_items', 'column' => 'subtotal', 'target' => 'total_amount', 'tolerance' => 0.05],
        ];

        $issues = $validator->validate($extracted, $schema, $rules, 0.75);
        $codes = array_map(static fn ($issue): string => $issue->code, $issues);

        $this->assertTrue($validator->hasErrors($issues));
        $this->assertContains('invalid_cpf_cnpj', $codes);
        $this->assertContains('low_confidence', $codes);
        $this->assertContains('invalid_email', $codes);
        $this->assertContains('missing_required_column', $codes);
        $this->assertContains('date_order_mismatch', $codes);
        $this->assertContains('number_order_mismatch', $codes);
        $this->assertContains('table_sum_mismatch', $codes);

        $repairContext = $validator->buildRepairContext($issues, $extracted);
        $this->assertStringContainsString('invalid_cpf_cnpj', $repairContext);
        $this->assertStringNotContainsString('low_confidence', $repairContext);
    }

    public function test_it_flags_low_confidence_as_warning_only(): void
    {
        $validator = new ExtractionValidator;

        $schema = [
            new SchemaField('title', FieldType::STRING, required: true),
        ];

        $extracted = [
            'title' => new ExtractedField('title', 'Documento técnico', 0.55),
        ];

        $issues = $validator->validate($extracted, $schema, [], 0.75);

        $this->assertCount(1, $issues);
        $this->assertSame(IssueSeverity::WARNING, $issues[0]->severity);
        $this->assertFalse($validator->hasErrors($issues));
    }
}
