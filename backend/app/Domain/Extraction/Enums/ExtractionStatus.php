<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Enums;

enum ExtractionStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
}
