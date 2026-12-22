<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\DTOs\ExtractedField;
use App\Domain\Extraction\DTOs\SchemaField;
use App\Domain\Extraction\DTOs\ValidationIssue;
use App\Domain\Extraction\Enums\FieldType;
use App\Domain\Extraction\Enums\IssueSeverity;
use DateTimeImmutable;

final class ExtractionValidator
{
    public function __construct(
        private readonly BrazilianDocumentValidator $documentValidator = new BrazilianDocumentValidator,
    ) {}

    /**
     * @param  array<string, ExtractedField>  $extractedFields
     * @param  array<int, SchemaField>  $schemaFields
     * @param  array<int, array<string, mixed>>  $validationRules
     * @return array<int, ValidationIssue>
     */
    public function validate(
        array $extractedFields,
        array $schemaFields,
        array $validationRules = [],
        float $confidenceThreshold = 0.75,
    ): array {
        $issues = [];

        foreach ($schemaFields as $schemaField) {
            $extracted = $extractedFields[$schemaField->name] ?? null;
            $value = $extracted?->value;
            $isEmpty = $this->isEmptyValue($value);

            if ($schemaField->required && $isEmpty) {
                $issues[] = new ValidationIssue(
                    field: $schemaField->name,
                    code: 'missing_required',
                    message: "Campo obrigatório '{$schemaField->name}' não foi encontrado no documento",
                    severity: IssueSeverity::ERROR,
                );

                continue;
            }

            if ($isEmpty) {
                continue;
            }

            if ($extracted !== null && $extracted->confidence < $confidenceThreshold) {
                $pct = (int) round($extracted->confidence * 100);
                $minPct = (int) round($confidenceThreshold * 100);

                $issues[] = new ValidationIssue(
                    field: $schemaField->name,
                    code: 'low_confidence',
                    message: "Confiança de {$pct}% abaixo do limite configurado ({$minPct}%)",
                    severity: IssueSeverity::WARNING,
                );
            }

            $issues = [
                ...$issues,
                ...$this->validateFieldValue($schemaField, $value),
            ];
        }

        foreach ($validationRules as $rule) {
            $ruleIssue = $this->evaluateCrossFieldRule($rule, $extractedFields);

            if ($ruleIssue !== null) {
                $issues[] = $ruleIssue;
            }
        }

        return $issues;
    }

    /**
     * @param  array<int, ValidationIssue>  $issues
     */
    public function hasErrors(array $issues): bool
    {
        foreach ($issues as $issue) {
            if ($issue->severity === IssueSeverity::ERROR) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, ValidationIssue>  $issues
     * @param  array<string, ExtractedField>  $previousFields
     */
    public function buildRepairContext(array $issues, array $previousFields): string
    {
        $errorLines = [];

        foreach ($issues as $issue) {
            if ($issue->severity !== IssueSeverity::ERROR) {
                continue;
            }

            $errorLines[] = "- [{$issue->field}] ({$issue->code}): {$issue->message}";
        }

        $previousValues = [];

        foreach ($previousFields as $name => $field) {
            $previousValues[$name] = $field->value;
        }

        $encodedPrevious = json_encode($previousValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}';

        return implode("\n", [
            'The previous extraction attempt failed deterministic validation rules',
            'Review the document text carefully and fix the invalid fields below',
            'Do NOT fabricate values: if a required value truly does not exist in the text, keep it null with confidence 0.0 and explain why in warning',
            '',
            'Validation errors to fix:',
            ...$errorLines,
            '',
            'Previous extracted values:',
            $encodedPrevious,
        ]);
    }

    /**
     * @return array<int, ValidationIssue>
     */
    private function validateFieldValue(SchemaField $field, mixed $value): array
    {
        if ($field->type === FieldType::STRING_LIST) {
            if (! is_array($value) || ! array_is_list($value)) {
                return [new ValidationIssue(
                    field: $field->name,
                    code: 'invalid_list',
                    message: "Campo '{$field->name}' deve ser uma lista de textos",
                )];
            }

            foreach ($value as $index => $item) {
                if (! is_string($item) || trim($item) === '') {
                    return [new ValidationIssue(
                        field: "{$field->name}[{$index}]",
                        code: 'invalid_list_item',
                        message: "Item #{$index} de '{$field->name}' deve ser um texto não vazio",
                    )];
                }
            }

            return [];
        }

        if ($field->type === FieldType::TABLE) {
            return $this->validateTableValue($field, $value);
        }

        return $this->validateScalarValue(
            fieldPath: $field->name,
            type: $field->type,
            value: $value,
            options: $field->options,
        );
    }

    /**
     * @return array<int, ValidationIssue>
     */
    private function validateTableValue(SchemaField $field, mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [new ValidationIssue(
                field: $field->name,
                code: 'invalid_table',
                message: "Campo '{$field->name}' deve ser uma tabela (lista de registros)!",
            )];
        }

        $issues = [];

        foreach ($value as $rowIndex => $row) {
            if (! is_array($row)) {
                $issues[] = new ValidationIssue(
                    field: "{$field->name}[{$rowIndex}]",
                    code: 'invalid_table_row',
                    message: "Linha #{$rowIndex} de '{$field->name}' deve ser um objeto estruturado!",
                );

                continue;
            }

            foreach ($field->columns as $column) {
                $cellPath = "{$field->name}[{$rowIndex}].{$column->name}";
                $cellValue = $row[$column->name] ?? null;

                if ($column->required && $this->isEmptyValue($cellValue)) {
                    $issues[] = new ValidationIssue(
                        field: $cellPath,
                        code: 'missing_required_column',
                        message: "Coluna obrigatória '{$column->name}' vazia na linha #{$rowIndex}",
                    );

                    continue;
                }

                if ($this->isEmptyValue($cellValue)) {
                    continue;
                }

                $issues = [
                    ...$issues,
                    ...$this->validateScalarValue(
                        fieldPath: $cellPath,
                        type: $column->type,
                        value: $cellValue,
                        options: $column->options,
                    ),
                ];
            }
        }

        return $issues;
    }

    /**
     * @param  array<int, string>  $options
     * @return array<int, ValidationIssue>
     */
    private function validateScalarValue(string $fieldPath, FieldType $type, mixed $value, array $options): array
    {
        return match ($type) {
            FieldType::DATE => $this->isIsoDate($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_date', "Valor '{$this->stringify($value)}' não está no formato ISO (YYYY-MM-DD)!"),
            ],
            FieldType::CPF_CNPJ => is_string($value) && $this->documentValidator->isValid($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_cpf_cnpj', "CPF/CNPJ '{$this->stringify($value)}' possui dígitos verificadores inválidos"),
            ],
            FieldType::EMAIL => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? [] : [
                new ValidationIssue($fieldPath, 'invalid_email', "E-mail '{$this->stringify($value)}' é inválido"),
            ],
            FieldType::URL => is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false ? [] : [
                new ValidationIssue($fieldPath, 'invalid_url', "URL '{$this->stringify($value)}' é inválida"),
            ],
            FieldType::PHONE => $this->isValidPhone($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_phone', "Telefone '{$this->stringify($value)}' não possui quantidade válida de dígitos"),
            ],
            FieldType::NUMBER, FieldType::CURRENCY => is_numeric($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_number', "Valor '{$this->stringify($value)}' deve ser numérico!"),
            ],
            FieldType::PERCENTAGE => $this->validatePercentage($fieldPath, $value),
            FieldType::INTEGER => $this->isStrictInteger($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_integer', "Valor '{$this->stringify($value)}' deve ser um número inteiro!"),
            ],
            FieldType::BOOLEAN => is_bool($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_boolean', "Valor '{$this->stringify($value)}' deve ser booleano (true/false)!"),
            ],
            FieldType::ENUM => $options === [] || (is_string($value) && in_array($value, $options, true)) ? [] : [
                new ValidationIssue(
                    $fieldPath,
                    'invalid_enum',
                    "Valor '{$this->stringify($value)}' fora das opções permitidas (".implode(', ', $options).')',
                ),
            ],
            default => is_scalar($value) ? [] : [
                new ValidationIssue($fieldPath, 'invalid_string', "Campo '{$fieldPath}' deve ser texto!"),
            ],
        };
    }

    /**
     * @return array<int, ValidationIssue>
     */
    private function validatePercentage(string $fieldPath, mixed $value): array
    {
        if (! is_numeric($value)) {
            return [new ValidationIssue($fieldPath, 'invalid_percentage', "Percentual '{$this->stringify($value)}' deve ser numérico!")];
        }

        $numeric = (float) $value;

        if ($numeric < 0.0 || $numeric > 100.0) {
            return [new ValidationIssue(
                field: $fieldPath,
                code: 'percentage_out_of_range',
                message: "Percentual {$numeric}% fora da faixa usual de 0% a 100%",
                severity: IssueSeverity::WARNING,
            )];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  array<string, ExtractedField>  $extractedFields
     */
    private function evaluateCrossFieldRule(array $rule, array $extractedFields): ?ValidationIssue
    {
        $type = $rule['type'] ?? null;

        if ($type === 'date_gte') {
            $field = (string) ($rule['field'] ?? '');
            $afterOrEqual = (string) ($rule['after_or_equal'] ?? '');

            $left = $extractedFields[$field]->value ?? null;
            $right = $extractedFields[$afterOrEqual]->value ?? null;

            if ($this->isIsoDate($left) && $this->isIsoDate($right) && (string) $left < (string) $right) {
                return new ValidationIssue(
                    field: $field,
                    code: 'date_order_mismatch',
                    message: "Data '{$field}' ({$left}) não pode ser anterior a '{$afterOrEqual}' ({$right})!",
                );
            }

            return null;
        }

        if ($type === 'table_sum_matches') {
            $tableField = (string) ($rule['table'] ?? '');
            $column = (string) ($rule['column'] ?? '');
            $targetField = (string) ($rule['target'] ?? '');
            $tolerance = (float) ($rule['tolerance'] ?? 0.05);

            $rows = $extractedFields[$tableField]->value ?? null;
            $target = $extractedFields[$targetField]->value ?? null;

            if (! is_array($rows) || $rows === [] || ! is_numeric($target)) {
                return null;
            }

            $sum = 0.0;
            $counted = 0;

            foreach ($rows as $row) {
                if (is_array($row) && isset($row[$column]) && is_numeric($row[$column])) {
                    $sum += (float) $row[$column];
                    $counted++;
                }
            }

            if ($counted === 0) {
                return null;
            }

            $targetFloat = (float) $target;

            if (abs($sum - $targetFloat) > $tolerance) {
                $formattedSum = number_format($sum, 2, '.', '');
                $formattedTarget = number_format($targetFloat, 2, '.', '');

                return new ValidationIssue(
                    field: $targetField,
                    code: 'table_sum_mismatch',
                    message: "Soma de '{$tableField}.{$column}' ({$formattedSum}) diverge de '{$targetField}' ({$formattedTarget})!",
                );
            }

            return null;
        }

        if ($type === 'number_lte') {
            $field = (string) ($rule['field'] ?? '');
            $maxField = (string) ($rule['max_field'] ?? '');

            $left = $extractedFields[$field]->value ?? null;
            $right = $extractedFields[$maxField]->value ?? null;

            if (is_numeric($left) && is_numeric($right) && (float) $left > (float) $right) {
                return new ValidationIssue(
                    field: $field,
                    code: 'number_order_mismatch',
                    message: "Valor de '{$field}' ({$left}) não pode exceder '{$maxField}' ({$right})!",
                );
            }
        }

        return null;
    }

    private function isEmptyValue(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value) && trim($value) === '') {
            return true;
        }

        return is_array($value) && $value === [];
    }

    private function isIsoDate(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function isValidPhone(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        $length = strlen($digits);

        return $length >= 8 && $length <= 15;
    }

    private function isStrictInteger(mixed $value): bool
    {
        if (is_int($value)) {
            return true;
        }

        if (is_float($value)) {
            return floor($value) === $value;
        }

        return is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1;
    }

    private function stringify(mixed $value): string
    {
        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE) ?: gettype($value);
    }
}
