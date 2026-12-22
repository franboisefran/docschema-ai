<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Exceptions\AiGuardrailException;
use App\Models\ExtractionJob;

final class AiBudgetGuard
{
    public function assertInputWithinLimit(string $documentText): void
    {
        $maxChars = (int) config('ai.guardrails.max_input_chars', 60_000);

        if ($maxChars <= 0) {
            return;
        }

        $length = mb_strlen($documentText);

        if ($length > $maxChars) {
            throw AiGuardrailException::inputTooLarge($length, $maxChars);
        }
    }

    public function assertWithinDailyBudget(): void
    {
        $maxUsd = (float) config('ai.guardrails.daily_budget_usd', 1.00);
        $maxTokens = (int) config('ai.guardrails.daily_max_tokens', 500_000);

        if ($maxUsd <= 0 && $maxTokens <= 0) {
            return;
        }

        $todayTotals = ExtractionJob::query()
            ->whereDate('completed_at', today())
            ->whereNull('reused_from_job_id')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as total_cost, COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->first();

        $spentUsd = (float) ($todayTotals?->total_cost ?? 0);
        $usedTokens = (int) ($todayTotals?->total_tokens ?? 0);

        if ($maxUsd > 0 && $spentUsd >= $maxUsd) {
            throw AiGuardrailException::dailyBudgetExceeded($spentUsd, $maxUsd);
        }

        if ($maxTokens > 0 && $usedTokens >= $maxTokens) {
            throw AiGuardrailException::dailyTokensExceeded($usedTokens, $maxTokens);
        }
    }
}
