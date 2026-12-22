<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\Services\ReviewDiffCalculator;
use PHPUnit\Framework\TestCase;

class ReviewDiffCalculatorTest extends TestCase
{
    public function test_it_computes_only_fields_changed_by_human_reviewer(): void
    {
        $calculator = new ReviewDiffCalculator;

        $extracted = [
            'issuer_name' => ['name' => 'issuer_name', 'value' => 'Nebulosa Ltda', 'confidence' => 0.98, 'warning' => null],
            'total_amount' => ['name' => 'total_amount', 'value' => 1500.0, 'confidence' => 0.82, 'warning' => null],
            'skills' => ['name' => 'skills', 'value' => ['PHP', 'Laravel'], 'confidence' => 0.90, 'warning' => null],
        ];

        $reviewed = [
            'issuer_name' => '  Nebulosa Ltda  ',
            'total_amount' => 1550.5,
            'skills' => ['PHP', 'Laravel', 'PostgreSQL'],
        ];

        $diff = $calculator->compute($extracted, $reviewed);

        $this->assertCount(2, $diff);
        $this->assertSame('total_amount', $diff[0]['field']);
        $this->assertSame(1500.0, $diff[0]['ai_value']);
        $this->assertSame(1550.5, $diff[0]['human_value']);
        $this->assertSame(0.82, $diff[0]['ai_confidence']);
        $this->assertSame('skills', $diff[1]['field']);
    }
}
