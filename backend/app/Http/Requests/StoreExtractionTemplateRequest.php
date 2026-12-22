<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Extraction\Enums\FieldType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreExtractionTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $columnTypes = array_values(array_map(
            static fn (FieldType $type): string => $type->value,
            array_filter(
                FieldType::cases(),
                static fn (FieldType $type): bool => $type->isColumnCompatible(),
            ),
        ));

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'change_note' => ['nullable', 'string', 'max:255'],
            'confidence_threshold' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'fields' => ['required', 'array', 'min:1', 'max:50'],
            'fields.*.name' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'fields.*.type' => ['required', Rule::enum(FieldType::class)],
            'fields.*.description' => ['nullable', 'string', 'max:255'],
            'fields.*.required' => ['boolean'],
            'fields.*.group' => ['nullable', 'string', 'max:64'],
            'fields.*.options' => ['nullable', 'array'],
            'fields.*.options.*' => ['string', 'max:64'],
            'fields.*.columns' => ['nullable', 'array', 'max:15'],
            'fields.*.columns.*.name' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'fields.*.columns.*.type' => ['required', Rule::in($columnTypes)],
            'fields.*.columns.*.description' => ['nullable', 'string', 'max:255'],
            'fields.*.columns.*.required' => ['boolean'],
            'fields.*.columns.*.options' => ['nullable', 'array'],
            'fields.*.columns.*.options.*' => ['string', 'max:64'],
            'validation_rules' => ['nullable', 'array', 'max:20'],
            'validation_rules.*.type' => ['required', Rule::in(['date_gte', 'table_sum_matches', 'number_lte'])],
            'validation_rules.*.field' => ['nullable', 'string', 'max:64'],
            'validation_rules.*.after_or_equal' => ['nullable', 'string', 'max:64'],
            'validation_rules.*.max_field' => ['nullable', 'string', 'max:64'],
            'validation_rules.*.table' => ['nullable', 'string', 'max:64'],
            'validation_rules.*.column' => ['nullable', 'string', 'max:64'],
            'validation_rules.*.target' => ['nullable', 'string', 'max:64'],
            'validation_rules.*.tolerance' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fields = $this->input('fields', []);

            if (! is_array($fields)) {
                return;
            }

            foreach ($fields as $index => $field) {
                if (! is_array($field)) {
                    continue;
                }

                if (($field['type'] ?? null) === FieldType::TABLE->value) {
                    $columns = $field['columns'] ?? [];

                    if (! is_array($columns) || $columns === []) {
                        $validator->errors()->add(
                            "fields.{$index}.columns",
                            'Campos do tipo table precisam definir ao menos uma coluna',
                        );

                        continue;
                    }

                    $seen = [];

                    foreach ($columns as $colIndex => $column) {
                        $colName = is_array($column) ? ($column['name'] ?? null) : null;

                        if (! is_string($colName)) {
                            continue;
                        }

                        if (isset($seen[$colName])) {
                            $validator->errors()->add(
                                "fields.{$index}.columns.{$colIndex}.name",
                                "A coluna '{$colName}' está duplicada nesta tabela",
                            );
                        }

                        $seen[$colName] = true;
                    }
                }
            }
        });
    }
}
