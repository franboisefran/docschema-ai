<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Exceptions;

use RuntimeException;

final class ExtractionException extends RuntimeException
{
    public static function fileNotFound(string $path): self
    {
        return new self("PDF file not found at path: {$path}");
    }

    public static function emptyPdfText(): self
    {
        return new self('Could not extract readable text from this PDF. It may be scanned or image-only');
    }

    public static function missingApiKey(string $driver): self
    {
        return new self("API key is not configured for AI driver [{$driver}]");
    }

    public static function providerRequestFailed(string $driver, int $status, string $message): self
    {
        return new self("AI provider [{$driver}] request failed (HTTP {$status}): {$message}");
    }

    public static function invalidStructuredResponse(string $driver): self
    {
        return new self("AI provider [{$driver}] returned an invalid or malformed JSON payload");
    }
}
