<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\DTOs\TableColumn;
use App\Domain\Extraction\Enums\FieldType;

final class JsonSchemaBuilder
{
    /**
     * @param  array<int, SchemaField>  $fields
     * @return array<string, mixed>
     */
    public function build(array $fields): array
    {
        $properties = [];
        $required = [];

        foreach ($fields as $field) {
            $properties[$field->name] = $this->buildFieldSchema($field);
            $required[] = $field->name;
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFieldSchema(SchemaField $field): array
    {
        $valueSchema = match ($field->type) {
            FieldType::STRING_LIST => $this->buildStringListSchema($field),
            FieldType::TABLE => $this->buildTableSchema($field),
            default => $this->buildScalarSchema(
                type: $field->type,
                description: $field->description,
                options: $field->options,
            ),
        };

        return [
            'type' => 'object',
            'properties' => [
                'value' => $valueSchema,
                'confidence' => [
                    'type' => 'number',
                    'description' => 'Confidence score from 0.0 (not found) to 1.0 (explicitly stated in the document)',
                ],
                'warning' => [
                    'type' => 'string',
                    'nullable' => true,
                    'description' => 'Brief warning if the value is missing, ambiguous, or inferred; null otherwise',
                ],
            ],
            'required' => ['value', 'confidence'],
        ];
    }

    /**
     * @param  array<int, string>  $options
     * @return array<string, mixed>
     */
    private function buildScalarSchema(FieldType $type, string $description, array $options): array
    {
        $fullDescription = $this->composeDescription($description, $type->promptHint());

        $schema = [
            'type' => $type->toJsonSchemaType(),
            'nullable' => true,
        ];

        if ($fullDescription !== '') {
            $schema['description'] = $fullDescription;
        }

        if ($type === FieldType::ENUM && $options !== []) {
            $schema['enum'] = $options;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStringListSchema(SchemaField $field): array
    {
        $fullDescription = $this->composeDescription($field->description, $field->type->promptHint());

        $schema = [
            'type' => 'array',
            'nullable' => true,
            'items' => [
                'type' => 'string',
            ],
        ];

        if ($fullDescription !== '') {
            $schema['description'] = $fullDescription;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTableSchema(SchemaField $field): array
    {
        $fullDescription = $this->composeDescription($field->description, $field->type->promptHint());

        $rowProperties = [];
        $rowRequired = [];

        foreach ($field->columns as $column) {
            $rowProperties[$column->name] = $this->buildColumnSchema($column);
            $rowRequired[] = $column->name;
        }

        if ($rowProperties === []) {
            $rowProperties['value'] = [
                'type' => 'string',
                'nullable' => true,
            ];
            $rowRequired[] = 'value';
        }

        $schema = [
            'type' => 'array',
            'nullable' => true,
            'items' => [
                'type' => 'object',
                'properties' => $rowProperties,
                'required' => $rowRequired,
            ],
        ];

        if ($fullDescription !== '') {
            $schema['description'] = $fullDescription;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildColumnSchema(TableColumn $column): array
    {
        return $this->buildScalarSchema(
            type: $column->type,
            description: $column->description,
            options: $column->options,
        );
    }

    private function composeDescription(string $description, ?string $hint): string
    {
        $parts = array_filter([
            trim($description),
            $hint !== null ? trim($hint) : '',
        ], static fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }
}
