<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Services\ExtractionJobSubmissionService;
use App\Domain\Extraction\Services\SampleDocumentCatalog;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExtractionJobResource;
use App\Models\ExtractionTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SampleDocumentController extends Controller
{
    public function index(SampleDocumentCatalog $catalog): JsonResponse
    {
        $items = $catalog->list();
        $slugs = array_column($items, 'template_slug');

        $templatesBySlug = ExtractionTemplate::query()
            ->whereIn('slug', $slugs)
            ->get(['id', 'name', 'slug', 'version'])
            ->keyBy('slug');

        $data = array_map(static function (array $item) use ($templatesBySlug): array {
            $template = $templatesBySlug->get($item['template_slug']);

            return [
                ...$item,
                'template_id' => $template?->id,
                'template_name' => $template?->name,
                'available' => $template !== null,
            ];
        }, $items);

        return response()->json(['data' => $data]);
    }

    public function extract(
        Request $request,
        string $slug,
        SampleDocumentCatalog $catalog,
        ExtractionJobSubmissionService $submissionService,
    ): JsonResponse {
        $sample = $catalog->build($slug);

        if ($sample === null) {
            abort(404, 'Documento de amostra não encontrado');
        }

        $template = ExtractionTemplate::query()
            ->where('slug', $sample['template_slug'])
            ->first();

        if ($template === null) {
            return response()->json([
                'message' => "Template '{$sample['template_slug']}' não encontrado. Execute o seeder de templates",
            ], 422);
        }

        $forceReprocess = (bool) $request->boolean('force_reprocess', false);

        $submitted = $submissionService->submitRawPdf(
            template: $template,
            filename: $sample['filename'],
            binaryContent: $sample['content'],
            forceReprocess: $forceReprocess,
        );

        $job = $submitted['job']->load('template');

        return (new ExtractionJobResource($job))
            ->additional(['meta' => ['deduplicated' => $submitted['deduplicated'], 'sample_slug' => $slug]])
            ->response()
            ->setStatusCode($submitted['deduplicated'] ? 200 : 202);
    }
}
