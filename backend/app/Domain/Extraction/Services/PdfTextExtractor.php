<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Exceptions\ExtractionException;
use Smalot\PdfParser\Parser;
use Throwable;

final class PdfTextExtractor
{
    public function __construct(
        private readonly Parser $parser = new Parser(),
    ) {}

    public function extract(string $filePath, int $maxCharacters = 60_000): string
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw ExtractionException::fileNotFound($filePath);
        }

        try {
            $pdf = $this->parser->parseFile($filePath);
            $rawText = $pdf->getText();
        } catch (Throwable $e) {
            throw new ExtractionException("Failed to parse PDF file: {$e->getMessage()}", previous: $e);
        }

        $normalized = $this->normalize($rawText);

        if ($normalized === '') {
            throw ExtractionException::emptyPdfText();
        }

        if (mb_strlen($normalized) > $maxCharacters) {
            return mb_substr($normalized, 0, $maxCharacters);
        }

        return $normalized;
    }

    private function normalize(string $text): string
    {
        $text = preg_replace('/\r\n|\r/', "\n", $text) ?? $text;
        $text = preg_replace('/\t+/', ' ', $text) ?? $text;
        $text = preg_replace('/[ ]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }
}