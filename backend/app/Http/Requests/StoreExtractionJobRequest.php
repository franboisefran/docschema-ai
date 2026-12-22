<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreExtractionJobRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            'force_reprocess' => ['sometimes', 'boolean'],
        ];
    }
}
