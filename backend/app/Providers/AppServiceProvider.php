<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Extraction\Contracts\AiExtractorDriver;
use App\Domain\Extraction\Drivers\GeminiDriver;
use App\Domain\Extraction\Services\JsonSchemaBuilder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiExtractorDriver::class, function ($app): AiExtractorDriver {
            $driver = (string) config('ai.driver', 'gemini');

            return match ($driver) {
                'gemini' => new GeminiDriver(
                    apiKey: (string) config('ai.drivers.gemini.api_key', ''),
                    model: (string) config('ai.drivers.gemini.model', 'gemini-3.5-flash-lite'),
                    baseUrl: (string) config('ai.drivers.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'),
                    timeout: (int) config('ai.drivers.gemini.timeout', 60),
                    schemaBuilder: $app->make(JsonSchemaBuilder::class),
                ),
                default => throw new InvalidArgumentException("Unsupported AI extractor driver [{$driver}]."),
            };
        });
    }

    public function boot(): void
    {
        RateLimiter::for('extractions', function (Request $request): array {
            $key = $request->user()?->id
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            $perMinute = (int) config('ai.guardrails.rate_limit_per_minute', 10);
            $perDay = (int) config('ai.guardrails.rate_limit_per_day', 60);

            return [
                Limit::perMinute($perMinute)->by($key),
                Limit::perDay($perDay)->by($key),
            ];
        });

        RateLimiter::for('integrations', function (Request $request): Limit {
            $key = $request->user()?->id
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });
    }
}
