<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\Services\TokenCostCalculator;
use Tests\TestCase;

class TokenCostCalculatorTest extends TestCase
{
    public function test_it_calculates_estimated_cost_in_usd_from_tokens(): void
    {
        $calculator = new TokenCostCalculator;

        // gemini-3.5-flash-lite: input $0.10 / 1M, output $0.40 / 1M
        // 100k input = $0.01, 50k output = $0.02 => $0.03
        $cost = $calculator->calculate('gemini-3.5-flash-lite', 100_000, 50_000);

        $this->assertSame(0.03, $cost);
        $this->assertNull($calculator->calculate('gemini-3.5-flash-lite', null, null));
    }
}
