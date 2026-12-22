<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\WebhookEndpoint;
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

        return [
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url:http,https', 'max:500'],
            'secret' => ['nullable', 'string', 'min:16', 'max:128'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in($allowedEvents)],
            'extraction_template_id' => ['nullable', 'uuid', 'exists:extraction_templates,id'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
