<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Exceptions\ExtractionException;
use Illuminate\Support\Facades\Process;
use Smalot\PdfParser\Parser;
use Throwable;

class PdfTextExtractor
{
    public function __construct(
        private readonly Parser $parser = new Parser,
    ) {}

    public function extract(string $filePath, int $maxCharacters = 60_000): string
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw ExtractionException::fileNotFound($filePath);
        }

        $parserError = null;
        $normalized = '';

        try {
            $pdf = $this->parser->parseFile($filePath);
            $normalized = $this->normalize($pdf->getText());
        } catch (Throwable $e) {
            $parserError = $e;
        }

        if ($normalized === '') {
            $fallback = $this->extractWithPdftotext($filePath);

            if ($fallback !== '') {
                $normalized = $fallback;
            }
        }

        if ($normalized === '') {
            if ($parserError !== null) {
                throw new ExtractionException(
                    "Failed to parse PDF file: {$parserError->getMessage()}",
                    previous: $parserError,
                );
            }

            throw ExtractionException::emptyPdfText();
        }

        if (mb_strlen($normalized) > $maxCharacters) {
            return mb_substr($normalized, 0, $maxCharacters);
        }

        return $normalized;
    }

    protected function extractWithPdftotext(string $filePath): string
    {
        try {
            $result = Process::timeout(30)->run([
                'pdftotext',
                '-enc',
                'UTF-8',
                '-layout',
                $filePath,
                '-',
            ]);

            if (! $result->successful()) {
                return '';
            }

            return $this->normalize($result->output());
        } catch (Throwable) {
            return '';
        }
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
