<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Enums;

enum IssueSeverity: string
{
    case ERROR = 'error';
    case WARNING = 'warning';
}
