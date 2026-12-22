<?php

declare(strict_types=1);

namespace App\Domain\Extraction\DTOs;

final readonly class ExtractedField
{
    public float $confidence;

    public function __construct(
        public string $name,
        public mixed $value,
        float $confidence,
        public ?string $warning = null,
    ) {
        $this->confidence = max(0.0, min(1.0, $confidence));
    }

    /**
     * @return array{name: string, value: mixed, confidence: float, warning: ?string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'value' => $this->value,
            'confidence' => $this->confidence,
            'warning' => $this->warning,
        ];
    }
}
