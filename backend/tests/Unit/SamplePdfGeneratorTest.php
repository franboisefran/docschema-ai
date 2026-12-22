<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\Services\PdfTextExtractor;
use App\Domain\Extraction\Services\SampleDocumentCatalog;
use Tests\TestCase;

class SamplePdfGeneratorTest extends TestCase
{
    public function test_generated_sample_pdfs_are_parseable_by_pdf_text_extractor(): void
    {
        $catalog = new SampleDocumentCatalog;
        $extractor = new PdfTextExtractor;

        foreach ($catalog->list() as $item) {
            $sample = $catalog->build($item['slug']);
            $this->assertNotNull($sample);
            $this->assertStringStartsWith('%PDF-1.4', $sample['content']);

            $tmpPath = tempnam(sys_get_temp_dir(), 'docschema_sample_').'.pdf';
            file_put_contents($tmpPath, $sample['content']);

            try {
                $text = $extractor->extract($tmpPath);
                $this->assertGreaterThan(100, mb_strlen($text));
            } finally {
                @unlink($tmpPath);
            }
        }
    }
}
