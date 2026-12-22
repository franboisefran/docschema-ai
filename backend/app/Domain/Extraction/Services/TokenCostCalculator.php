<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

final class TokenCostCalculator
{
    public function calculate(string $model, ?int $promptTokens, ?int $completionTokens): ?float
    {
        if ($promptTokens === null && $completionTokens === null) {
            return null;
        }

        $pricingTable = config('ai.pricing', []);
        $rates = is_array($pricingTable)
            ? ($pricingTable[$model] ?? $pricingTable['default'] ?? ['input' => 0.10, 'output' => 0.40])
            : ['input' => 0.10, 'output' => 0.40];

        $inputRate = (float) ($rates['input'] ?? 0.10);
        $outputRate = (float) ($rates['output'] ?? 0.40);

        $inputCost = (($promptTokens ?? 0) / 1_000_000) * $inputRate;
        $outputCost = (($completionTokens ?? 0) / 1_000_000) * $outputRate;

        return round($inputCost + $outputCost, 6);
    }
}
