<?php

declare(strict_types=1);

namespace App\Domain\Extraction\DTOs;

use App\Domain\Extraction\Enums\IssueSeverity;

final readonly class ValidationIssue
{
    public function __construct(
        public string $field,
        public string $code,
        public string $message,
        public IssueSeverity $severity = IssueSeverity::ERROR,
    ) {}

    /**
     * @return array{field: string, code: string, message: string, severity: string}
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'code' => $this->code,
            'message' => $this->message,
            'severity' => $this->severity->value,
        ];
    }
}
