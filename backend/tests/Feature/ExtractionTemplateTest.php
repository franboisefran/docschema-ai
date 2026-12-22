<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExtractionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtractionTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'service' => 'docschema-ai-api',
            ]);
    }

    public function test_it_lists_templates_ordered_by_name(): void
    {
        $this->createTemplate('Template beta', 'template-beta');
        $this->createTemplate('Template alpha', 'template-alpha');

        $response = $this->getJson('/api/templates')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame(
            ['Template alpha', 'Template beta'],
            array_column($response->json('data'), 'name'),
        );
    }

    public function test_it_creates_a_template_with_tables_rules_and_initial_version(): void
    {
        $payload = [
            'name' => 'Template padrão',
            'description' => 'Fixture schema description',
            'confidence_threshold' => 0.8,
            'validation_rules' => [
                [
                    'type' => 'table_sum_matches',
                    'table' => 'line_items',
                    'column' => 'subtotal',
                    'target' => 'total_amount',
                    'tolerance' => 0.05,
                ],
            ],
            'fields' => [
                [
                    'name' => 'total_amount',
                    'type' => 'currency',
                    'description' => 'Valor total',
                    'required' => true,
                    'group' => 'Financeiro',
                    'options' => [],
                ],
                [
                    'name' => 'line_items',
                    'type' => 'table',
                    'description' => 'Tabela de itens',
                    'required' => false,
                    'group' => 'Itens',
                    'columns' => [
                        ['name' => 'description', 'type' => 'string', 'required' => true],
                        ['name' => 'subtotal', 'type' => 'currency', 'required' => true],
                    ],
                ],
            ],
        ];

        $first = $this->postJson('/api/templates', $payload)
            ->assertCreated()
            ->assertJsonPath('data.slug', 'template-padrao')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.fields_count', 2)
            ->assertJsonPath('data.fields.1.columns.0.name', 'description');

        $templateId = (string) $first->json('data.id');

        $this->getJson("/api/templates/{$templateId}/versions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.version', 1);

        $second = $this->postJson('/api/templates', $payload)
            ->assertCreated();

        $this->assertNotSame($first->json('data.slug'), $second->json('data.slug'));
        $this->assertStringStartsWith('template-padrao-', (string) $second->json('data.slug'));
    }

    public function test_it_validates_snake_case_unique_fields_and_table_columns(): void
    {
        $this->postJson('/api/templates', [
            'name' => 'Invalid Fixture Template',
            'fields' => [
                ['name' => 'InvalidCase', 'type' => 'string'],
                ['name' => 'duplicate_key', 'type' => 'string'],
                ['name' => 'duplicate_key', 'type' => 'number'],
                ['name' => 'empty_table', 'type' => 'table', 'columns' => []],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'fields.0.name',
                'fields.1.name',
                'fields.2.name',
                'fields.3.columns',
            ]);
    }

    public function test_it_updates_a_template_keeping_slug_and_incrementing_version(): void
    {
        $template = $this->createTemplate('Template original', 'template-original');
        $template->recordVersion('Versão inicial');

        $this->putJson("/api/templates/{$template->id}", [
            'name' => 'Template updated',
            'description' => 'Updated fixture description',
            'change_note' => 'Adicionado campo de lista',
            'fields' => [
                [
                    'name' => 'updated_field',
                    'type' => 'string_list',
                    'description' => 'Updated list field',
                    'required' => true,
                    'options' => [],
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Template updated')
            ->assertJsonPath('data.slug', 'template-original')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.fields.0.name', 'updated_field');

        $this->getJson("/api/templates/{$template->id}/versions")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.version', 2)
            ->assertJsonPath('data.0.change_note', 'Adicionado campo de lista');
    }

    public function test_it_deletes_a_template(): void
    {
        $template = $this->createTemplate('Template disposable', 'template-disposable');

        $this->deleteJson("/api/templates/{$template->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('extraction_templates', ['id' => $template->id]);
    }

    private function createTemplate(string $name, string $slug): ExtractionTemplate
    {
        return ExtractionTemplate::create([
            'name' => $name,
            'slug' => $slug,
            'description' => 'Fixture template description',
            'version' => 1,
            'fields' => [
                [
                    'name' => 'sample_field',
                    'type' => 'string',
                    'description' => 'Sample fixture field',
                    'required' => true,
                    'group' => null,
                    'options' => [],
                    'columns' => [],
                ],
            ],
        ]);
    }
}
