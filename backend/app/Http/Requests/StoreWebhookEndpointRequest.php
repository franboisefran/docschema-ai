<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Extraction\Services\WebhookUrlGuard;
use App\Models\WebhookEndpoint;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebhookEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowedEvents = [...WebhookEndpoint::AVAILABLE_EVENTS, '*'];
        $urlGuard = app(WebhookUrlGuard::class);

        return [
            'name' => ['required', 'string', 'max:120'],
            'url' => [
                'required',
                'url:http,https',
                'max:500',
                static function (string $attribute, mixed $value, Closure $fail) use ($urlGuard): void {
                    if (! is_string($value)) {
                        return;
                    }

                    if ($error = $urlGuard->validate($value)) {
                        $fail($error);
                    }
                },
            ],
            'secret' => ['nullable', 'string', 'min:16', 'max:128'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in($allowedEvents)],
            'extraction_template_id' => ['nullable', 'uuid', 'exists:extraction_templates,id'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
