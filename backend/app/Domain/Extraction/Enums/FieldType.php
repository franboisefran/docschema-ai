<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Enums;

enum FieldType: string
{
    case STRING = 'string';
    case NUMBER = 'number';
    case INTEGER = 'integer';
    case BOOLEAN = 'boolean';
    case DATE = 'date';
    case ENUM = 'enum';

    public function toJsonSchemaType(): string
    {
        return match ($this) {
            self::STRING, self::DATE, self::ENUM => 'string',
            self::NUMBER => 'number',
            self::INTEGER => 'integer',
            self::BOOLEAN => 'boolean',
        };
    }
}
