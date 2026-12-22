<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Exceptions;

use RuntimeException;

final class AiGuardrailException extends RuntimeException
{
    public static function inputTooLarge(int $actualChars, int $maxChars): self
    {
        return new self(
            "Documento excede o limite de segurança ({$actualChars} caracteres; máximo permitido: {$maxChars})",
        );
    }

    public static function dailyBudgetExceeded(float $spentUsd, float $limitUsd): self
    {
        $spent = number_format($spentUsd, 4);
        $limit = number_format($limitUsd, 2);

        return new self(
            "Limite diário de orçamento de IA atingido (\${$spent} / \${$limit} USD) - tente novamente amanhã",
        );
    }

    public static function dailyTokensExceeded(int $usedTokens, int $limitTokens): self
    {
        return new self(
            "Limite diário de tokens atingido ({$usedTokens} / {$limitTokens}) - tente novamente amanhã",
        );
    }
}
