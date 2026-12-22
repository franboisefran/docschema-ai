<?php

declare(strict_types=1);

return [
    'driver' => env('AI_EXTRACTOR_DRIVER', 'gemini'),

    'max_repair_attempts' => (int) env('AI_MAX_REPAIR_ATTEMPTS', 2),

    'drivers' => [
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'timeout' => (int) env('GEMINI_TIMEOUT', 60),
        ],
    ],
];
