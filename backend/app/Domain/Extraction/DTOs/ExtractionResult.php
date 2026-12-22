<?php

declare(strict_types=1);

namespace App\Domain\Extraction\DTOs;

final readonly class ExtractionResult
{
    /**
     * @param  array<string, ExtractedField>  $fields
     * @param  array<string, mixed>  $rawResponse
     */
    public function __construct(
        public array $fields,
        public string $driver,
        public string $model,
        public int $processingTimeMs,
        public array $rawResponse = [],
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
        public ?int $totalTokens = null,
    ) {}

    /**
     * @return array<string, array{name: string, value: mixed, confidence: float, warning: ?string}>
     */
    public function fieldsToArray(): array
    {
        return array_map(
            static fn (ExtractedField $field): array => $field->toArray(),
            $this->fields,
        );
    }
}
