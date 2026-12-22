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

    public function test_it_creates_a_template_and_generates_unique_slug_on_collision(): void
    {
        $payload = [
            'name' => 'Template padrão',
            'description' => 'Fixture schema description',
            'fields' => [
                [
                    'name' => 'numeric_field',
                    'type' => 'number',
                    'description' => 'Numeric fixture field',
                    'required' => true,
                    'options' => [],
                ],
                [
                    'name' => 'enum_field',
                    'type' => 'enum',
                    'description' => 'Enum fixture field',
                    'required' => false,
                    'options' => ['option_a', 'option_b'],
                ],
            ],
        ];

        $first = $this->postJson('/api/templates', $payload)
            ->assertCreated()
            ->assertJsonPath('data.slug', 'template-padrao')
            ->assertJsonCount(2, 'data.fields');

        $second = $this->postJson('/api/templates', $payload)
            ->assertCreated();

        $this->assertNotSame($first->json('data.slug'), $second->json('data.slug'));
        $this->assertStringStartsWith('template-padrao-', (string) $second->json('data.slug'));
    }

    public function test_it_validates_snake_case_and_unique_field_names(): void
    {
        $this->postJson('/api/templates', [
            'name' => 'Invalid Fixture Template',
            'fields' => [
                ['name' => 'InvalidCase', 'type' => 'string'],
                ['name' => 'duplicate_key', 'type' => 'string'],
                ['name' => 'duplicate_key', 'type' => 'number'],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'fields.0.name',
                'fields.1.name',
                'fields.2.name',
            ]);
    }

    public function test_it_updates_a_template_keeping_its_original_slug(): void
    {
        $template = $this->createTemplate('Template original', 'template-original');

        $this->putJson("/api/templates/{$template->id}", [
            'name' => 'Template updated',
            'description' => 'Updated fixture description',
            'fields' => [
                [
                    'name' => 'updated_field',
                    'type' => 'number',
                    'description' => 'Updated numeric field',
                    'required' => true,
                    'options' => [],
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Template updated')
            ->assertJsonPath('data.slug', 'template-original')
            ->assertJsonPath('data.fields.0.name', 'updated_field');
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
            'fields' => [
                [
                    'name' => 'sample_field',
                    'type' => 'string',
                    'description' => 'Sample fixture field',
                    'required' => true,
                    'options' => [],
                ],
            ],
        ]);
    }
}
