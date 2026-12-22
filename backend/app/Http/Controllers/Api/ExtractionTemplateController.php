<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Enums\FieldType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExtractionTemplateRequest;
use App\Http\Resources\ExtractionTemplateResource;
use App\Models\ExtractionTemplate;
use App\Models\ExtractionTemplateVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ExtractionTemplateController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $templates = ExtractionTemplate::query()
            ->orderBy('name')
            ->get();

        return ExtractionTemplateResource::collection($templates);
    }

    public function show(ExtractionTemplate $template): ExtractionTemplateResource
    {
        return new ExtractionTemplateResource($template);
    }

    public function versions(ExtractionTemplate $template): JsonResponse
    {
        $versions = $template->versions()
            ->get()
            ->map(static fn (ExtractionTemplateVersion $v): array => [
                'id' => $v->id,
                'version' => $v->version,
                'fields' => $v->fields,
                'validation_rules' => $v->validation_rules ?? [],
                'confidence_threshold' => $v->confidence_threshold,
                'change_note' => $v->change_note,
                'created_at' => $v->created_at?->toISOString(),
            ]);

        return response()->json(['data' => $versions]);
    }

    public function store(StoreExtractionTemplateRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $baseSlug = Str::slug($validated['name']);
        $slug = ExtractionTemplate::where('slug', $baseSlug)->exists()
            ? $baseSlug.'-'.Str::lower(Str::random(4))
            : $baseSlug;

        $template = ExtractionTemplate::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'fields' => $this->normalizeFields($validated['fields']),
            'version' => 1,
            'validation_rules' => array_values($validated['validation_rules'] ?? []),
            'confidence_threshold' => (float) ($validated['confidence_threshold'] ?? 0.75),
        ]);

        $template->recordVersion($validated['change_note'] ?? 'Versão inicial');

        return (new ExtractionTemplateResource($template))
            ->response()
            ->setStatusCode(201);
    }

    public function update(StoreExtractionTemplateRequest $request, ExtractionTemplate $template): ExtractionTemplateResource
    {
        $validated = $request->validated();

        $normalizedFields = $this->normalizeFields($validated['fields']);
        $normalizedRules = array_values($validated['validation_rules'] ?? []);
        $confidenceThreshold = (float) ($validated['confidence_threshold'] ?? $template->confidence_threshold ?? 0.75);

        $schemaChanged = $normalizedFields !== ($template->fields ?? [])
            || $normalizedRules !== ($template->validation_rules ?? [])
            || abs($confidenceThreshold - (float) ($template->confidence_threshold ?? 0.75)) > 0.001;

        $nextVersion = $schemaChanged
            ? (($template->version ?? 1) + 1)
            : ($template->version ?? 1);

        $template->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'fields' => $normalizedFields,
            'version' => $nextVersion,
            'validation_rules' => $normalizedRules,
            'confidence_threshold' => $confidenceThreshold,
        ]);

        if ($schemaChanged) {
            $template->recordVersion($validated['change_note'] ?? "Atualização para v{$nextVersion}");
        }

        return new ExtractionTemplateResource($template);
    }

    public function destroy(ExtractionTemplate $template): JsonResponse
    {
        $template->delete();

        return response()->json(status: 204);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    private function normalizeFields(array $fields): array
    {
        return array_map(static function (array $field): array {
            $group = isset($field['group']) && is_string($field['group']) && trim($field['group']) !== ''
                ? trim($field['group'])
                : null;

            $columns = $field['type'] === FieldType::TABLE->value
                ? array_map(
                    static fn (array $column): array => [
                        'name' => $column['name'],
                        'type' => $column['type'],
                        'description' => $column['description'] ?? '',
                        'required' => (bool) ($column['required'] ?? false),
                        'options' => array_values($column['options'] ?? []),
                    ],
                    array_values($field['columns'] ?? []),
                )
                : [];

            return [
                'name' => $field['name'],
                'type' => $field['type'],
                'description' => $field['description'] ?? '',
                'required' => (bool) ($field['required'] ?? true),
                'group' => $group,
                'options' => array_values($field['options'] ?? []),
                'columns' => $columns,
            ];
        }, $fields);
    }
}
