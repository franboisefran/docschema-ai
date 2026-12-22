<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreExtractionBatchRequest extends FormRequest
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
        return [
            'extraction_template_id' => ['required', 'uuid', 'exists:extraction_templates,id'],
            'name' => ['nullable', 'string', 'max:120'],
            'force_reprocess' => ['sometimes', 'boolean'],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }
}
