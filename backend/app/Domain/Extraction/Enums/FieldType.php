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
    case CPF_CNPJ = 'cpf_cnpj';
    case CURRENCY = 'currency';
    case PERCENTAGE = 'percentage';
    case EMAIL = 'email';
    case PHONE = 'phone';
    case URL = 'url';
    case STRING_LIST = 'string_list';
    case TABLE = 'table';

    public function isStructured(): bool
    {
        return match ($this) {
            self::STRING_LIST, self::TABLE => true,
            default => false,
        };
    }

    public function isColumnCompatible(): bool
    {
        return ! $this->isStructured();
    }

    public function toJsonSchemaType(): string
    {
        return match ($this) {
            self::STRING,
            self::DATE,
            self::ENUM,
            self::CPF_CNPJ,
            self::EMAIL,
            self::PHONE,
            self::URL => 'string',
            self::NUMBER,
            self::CURRENCY,
            self::PERCENTAGE => 'number',
            self::INTEGER => 'integer',
            self::BOOLEAN => 'boolean',
            self::STRING_LIST,
            self::TABLE => 'array',
        };
    }

    public function promptHint(): ?string
    {
        return match ($this) {
            self::DATE => 'Format strictly as ISO 8601 date (YYYY-MM-DD)',
            self::CPF_CNPJ => 'Return only a valid Brazilian CPF (11 digits) or CNPJ (14 digits)',
            self::CURRENCY => 'Return a numeric monetary value using dot as decimal separator, without currency symbols',
            self::PERCENTAGE => 'Return a numeric percentage value (e.g. 12.5 for 12.5%), without the % symbol',
            self::EMAIL => 'Return a valid email address',
            self::PHONE => 'Return phone number including area code when present',
            self::URL => 'Return a complete URL starting with http:// or https://',
            self::STRING_LIST => 'Return an array of distinct strings extracted from the document',
            self::TABLE => 'Return an array of structured row objects matching the defined columns',
            default => null,
        };
    }
}
