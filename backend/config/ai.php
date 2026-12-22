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

    // Estimated pricing in USD per 1,000,000 tokens
    'pricing' => [
        'gemini-3.5-flash-lite' => ['input' => 0.10, 'output' => 0.40],
        'gemini-2.5-flash-lite' => ['input' => 0.10, 'output' => 0.40],
        'gemini-2.5-flash' => ['input' => 0.30, 'output' => 2.50],
        'gemini-2.5-pro' => ['input' => 1.25, 'output' => 10.00],
        'default' => ['input' => 0.10, 'output' => 0.40],
    ],

    'guardrails' => [
        'max_input_chars' => (int) env('AI_MAX_INPUT_CHARS', 60_000),
        'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 4096),
        'daily_budget_usd' => (float) env('AI_DAILY_BUDGET_USD', 1.00),
        'daily_max_tokens' => (int) env('AI_DAILY_MAX_TOKENS', 500_000),
        'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 10),
        'rate_limit_per_day' => (int) env('AI_RATE_LIMIT_PER_DAY', 60),
    ],
];
