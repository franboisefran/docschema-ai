<?php

declare(strict_types=1);

namespace App\Domain\Extraction\DTOs;

use App\Domain\Extraction\Enums\FieldType;
use InvalidArgumentException;

final readonly class TableColumn
{
    /**
     * @param  array<int, string>  $options
     */
    public function __construct(
        public string $name,
        public FieldType $type,
        public string $description = '',
        public bool $required = false,
        public array $options = [],
    ) {
        if (! $type->isColumnCompatible()) {
            throw new InvalidArgumentException("Table column [{$name}] cannot use structured type [{$type->value}].");
        }
    }

    /**
     * @param  array{name: string, type: string, description?: string, required?: bool, options?: array<int, string>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            type: FieldType::from($data['type']),
            description: $data['description'] ?? '',
            required: (bool) ($data['required'] ?? false),
            options: array_values($data['options'] ?? []),
        );
    }

    /**
     * @return array{name: string, type: string, description: string, required: bool, options: array<int, string>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type->value,
            'description' => $this->description,
            'required' => $this->required,
            'options' => $this->options,
        ];
    }
}
