<?php

declare(strict_types=1);

namespace App\Domain\Extraction\DTOs;

use App\Domain\Extraction\Enums\FieldType;

final readonly class SchemaField
{
    /**
     * @param  array<int, string>  $options
     * @param  array<int, TableColumn>  $columns
     */
    public function __construct(
        public string $name,
        public FieldType $type,
        public string $description = '',
        public bool $required = true,
        public array $options = [],
        public ?string $group = null,
        public array $columns = [],
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     type: string,
     *     description?: string,
     *     required?: bool,
     *     options?: array<int, string>,
     *     group?: ?string,
     *     columns?: array<int, array{name: string, type: string, description?: string, required?: bool, options?: array<int, string>}>
     * }  $data
     */
    public static function fromArray(array $data): self
    {
        $columns = array_map(
            static fn (array $column): TableColumn => TableColumn::fromArray($column),
            array_values($data['columns'] ?? []),
        );

        $group = isset($data['group']) && is_string($data['group']) && trim($data['group']) !== ''
            ? trim($data['group'])
            : null;

        return new self(
            name: $data['name'],
            type: FieldType::from($data['type']),
            description: $data['description'] ?? '',
            required: (bool) ($data['required'] ?? true),
            options: array_values($data['options'] ?? []),
            group: $group,
            columns: $columns,
        );
    }

    /**
     * @return array{
     *     name: string,
     *     type: string,
     *     description: string,
     *     required: bool,
     *     options: array<int, string>,
     *     group: ?string,
     *     columns: array<int, array{name: string, type: string, description: string, required: bool, options: array<int, string>}>
     * }
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type->value,
            'description' => $this->description,
            'required' => $this->required,
            'options' => $this->options,
            'group' => $this->group,
            'columns' => array_map(
                static fn (TableColumn $column): array => $column->toArray(),
                $this->columns,
            ),
        ];
    }
}
