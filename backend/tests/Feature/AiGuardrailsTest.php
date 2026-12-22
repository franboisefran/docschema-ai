<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Exceptions\AiGuardrailException;
use App\Domain\Extraction\Services\AiBudgetGuard;
use App\Models\ExtractionJob;
use App\Models\ExtractionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiGuardrailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_blocks_documents_exceeding_max_input_chars(): void
    {
        config()->set('ai.guardrails.max_input_chars', 100);

        $guard = new AiBudgetGuard;
        $guard->assertInputWithinLimit(str_repeat('a', 100));

        $this->expectException(AiGuardrailException::class);
        $guard->assertInputWithinLimit(str_repeat('a', 101));
    }

    public function test_it_blocks_extraction_when_daily_budget_is_exceeded(): void
    {
        config()->set('ai.guardrails.daily_budget_usd', 0.50);
        config()->set('ai.guardrails.daily_max_tokens', 500_000);

        $template = ExtractionTemplate::create([
            'name' => 'Guardrail Template',
            'slug' => 'guardrail-template',
            'version' => 1,
            'fields' => [
                ['name' => 'code', 'type' => 'string', 'description' => 'Código', 'required' => true, 'group' => null, 'options' => [], 'columns' => []],
            ],
        ]);

        ExtractionJob::create([
            'extraction_template_id' => $template->id,
            'original_filename' => 'caro.pdf',
            'stored_path' => 'extractions/caro.pdf',
            'file_size_bytes' => 1024,
            'status' => ExtractionStatus::COMPLETED,
            'schema_snapshot' => $template->fields,
            'total_tokens' => 10_000,
            'estimated_cost_usd' => 0.55,
            'completed_at' => now(),
        ]);

        $this->expectException(AiGuardrailException::class);
        (new AiBudgetGuard)->assertWithinDailyBudget();
    }
}
