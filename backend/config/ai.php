<?php

declare(strict_types=1);

return [
    'driver' => env('AI_EXTRACTOR_DRIVER', 'gemini'),

    'drivers' => [
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', '<gemini-3 class="5"></gemini-3>-flash'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'timeout' => (int) env('GEMINI_TIMEOUT', 60),
        ],
    ],
];