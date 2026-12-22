<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExtractionTemplateRequest;
use App\Http\Resources\ExtractionTemplateResource;
use App\Models\ExtractionTemplate;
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
        ]);

        return (new ExtractionTemplateResource($template))
            ->response()
            ->setStatusCode(201);
    }

    public function update(StoreExtractionTemplateRequest $request, ExtractionTemplate $template): ExtractionTemplateResource
    {
        $validated = $request->validated();

        $template->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'fields' => $this->normalizeFields($validated['fields']),
        ]);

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
        return array_map(static fn (array $field): array => [
            'name' => $field['name'],
            'type' => $field['type'],
            'description' => $field['description'] ?? '',
            'required' => (bool) ($field['required'] ?? true),
            'options' => array_values($field['options'] ?? []),
        ], $fields);
    }
}
