<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\Enums\FieldType;
use App\Domain\Extraction\Services\JsonSchemaBuilder;
use PHPUnit\Framework\TestCase;

class JsonSchemaBuilderTest extends TestCase
{
    public function test_it_builds_structured_schema_for_scalar_date_and_enum_fields(): void
    {
        $builder = new JsonSchemaBuilder;

        $schema = $builder->build([
            new SchemaField('issuer_name', FieldType::STRING, 'Nome do emissor'),
            new SchemaField('issue_date', FieldType::DATE, 'Data de emissão'),
            new SchemaField('currency', FieldType::ENUM, 'Moeda', true, ['BRL', 'USD']),
        ]);

        $this->assertSame('object', $schema['type']);
        $this->assertSame(['issuer_name', 'issue_date', 'currency'], $schema['required']);

        $this->assertSame('string', $schema['properties']['issuer_name']['properties']['value']['type']);
        $this->assertStringContainsString(
            'YYYY-MM-DD',
            $schema['properties']['issue_date']['properties']['value']['description'],
        );
        $this->assertSame(['BRL', 'USD'], $schema['properties']['currency']['properties']['value']['enum']);
    }
}
