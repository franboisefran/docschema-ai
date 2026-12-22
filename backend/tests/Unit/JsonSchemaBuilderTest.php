<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\DTOs\TableColumn;
use App\Domain\Extraction\Enums\FieldType;
use App\Domain\Extraction\Services\JsonSchemaBuilder;
use PHPUnit\Framework\TestCase;

class JsonSchemaBuilderTest extends TestCase
{
    public function test_it_builds_structured_schema_for_scalar_semantic_list_and_table_fields(): void
    {
        $builder = new JsonSchemaBuilder;

        $schema = $builder->build([
            new SchemaField('issuer_document', FieldType::CPF_CNPJ, 'Documento do emissor', true, [], 'Emissor'),
            new SchemaField('issue_date', FieldType::DATE, 'Data de emissão'),
            new SchemaField('currency', FieldType::ENUM, 'Moeda', true, ['BRL', 'USD']),
            new SchemaField('keywords', FieldType::STRING_LIST, 'Palavras-chave', false),
            new SchemaField('line_items', FieldType::TABLE, 'Itens da fatura', false, [], 'Itens', [
                new TableColumn('description', FieldType::STRING, 'Descrição do item', true),
                new TableColumn('subtotal', FieldType::CURRENCY, 'Subtotal da linha', true),
            ]),
        ]);

        $this->assertSame('object', $schema['type']);
        $this->assertSame(
            ['issuer_document', 'issue_date', 'currency', 'keywords', 'line_items'],
            $schema['required'],
        );

        $docValue = $schema['properties']['issuer_document']['properties']['value'];
        $this->assertSame('string', $docValue['type']);
        $this->assertStringContainsString('CPF', $docValue['description']);

        $dateValue = $schema['properties']['issue_date']['properties']['value'];
        $this->assertStringContainsString('YYYY-MM-DD', $dateValue['description']);

        $enumValue = $schema['properties']['currency']['properties']['value'];
        $this->assertSame(['BRL', 'USD'], $enumValue['enum']);

        $listValue = $schema['properties']['keywords']['properties']['value'];
        $this->assertSame('array', $listValue['type']);
        $this->assertSame('string', $listValue['items']['type']);

        $tableValue = $schema['properties']['line_items']['properties']['value'];
        $this->assertSame('array', $tableValue['type']);
        $this->assertSame('object', $tableValue['items']['type']);
        $this->assertSame(['description', 'subtotal'], $tableValue['items']['required']);
        $this->assertSame('number', $tableValue['items']['properties']['subtotal']['type']);
    }
}
