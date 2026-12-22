<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Contracts;

use App\Domain\Extraction\DTOs\ExtractionResult;
use App\Domain\Extraction\DTOs\SchemaField;

interface AiExtractorDriver
{
    /**
     * @param  array<int, SchemaField>  $fields
     */
    public function extract(
        string $documentText,
        array $fields,
        ?string $repairContext = null,
    ): ExtractionResult;

    public function driverName(): string;
}
