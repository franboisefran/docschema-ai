<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\DTOs\SchemaField;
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
        $description = trim($field->description);

        if ($field->type === FieldType::DATE) {
            $description = trim($description.' Format as ISO 8601 date (YYYY-MM-DD)');
        }

        $valueSchema = [
            'type' => $field->type->toJsonSchemaType(),
            'nullable' => true,
        ];

        if ($description !== '') {
            $valueSchema['description'] = $description;
        }

        if ($field->type === FieldType::ENUM && $field->options !== []) {
            $valueSchema['enum'] = $field->options;
        }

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
}
