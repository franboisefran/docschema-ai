<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

final class ReviewDiffCalculator
{
    /**
     * @param  array<string, mixed>  $extractedData
     * @param  array<string, mixed>  $reviewedData
     * @return array<int, array{field: string, ai_value: mixed, human_value: mixed, ai_confidence: ?float}>
     */
    public function compute(array $extractedData, array $reviewedData): array
    {
        $diffs = [];
        $allKeys = array_values(array_unique([
            ...array_keys($extractedData),
            ...array_keys($reviewedData),
        ]));

        foreach ($allKeys as $fieldName) {
            if (! array_key_exists($fieldName, $reviewedData)) {
                continue;
            }

            $extractedEntry = $extractedData[$fieldName] ?? null;
            $aiValue = is_array($extractedEntry) && array_key_exists('value', $extractedEntry)
                ? $extractedEntry['value']
                : $extractedEntry;
            $aiConfidence = is_array($extractedEntry) && is_numeric($extractedEntry['confidence'] ?? null)
                ? (float) $extractedEntry['confidence']
                : null;

            $humanValue = $reviewedData[$fieldName];

            if (! $this->valuesAreEqual($aiValue, $humanValue)) {
                $diffs[] = [
                    'field' => (string) $fieldName,
                    'ai_value' => $aiValue,
                    'human_value' => $humanValue,
                    'ai_confidence' => $aiConfidence,
                ];
            }
        }

        return $diffs;
    }

    private function valuesAreEqual(mixed $left, mixed $right): bool
    {
        $normalizedLeft = $this->normalize($left);
        $normalizedRight = $this->normalize($right);

        if (is_numeric($normalizedLeft) && is_numeric($normalizedRight) && ! is_bool($normalizedLeft) && ! is_bool($normalizedRight)) {
            return abs((float) $normalizedLeft - (float) $normalizedRight) < 0.000001;
        }

        return $normalizedLeft === $normalizedRight;
    }

    private function normalize(mixed $value): mixed
    {
        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
            }

            ksort($value);

            return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
        }

        return $value;
    }
}
