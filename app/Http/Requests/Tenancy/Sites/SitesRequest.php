<?php

namespace Modules\Core\Http\Requests\Tenancy\Sites;

use Illuminate\Foundation\Http\FormRequest;

class SitesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // @asasflow:generated-rules:start
        return [
            'name' => ['required', 'string'],
            'code' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'],
            'email' => ['nullable', 'string', 'email'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
        // @asasflow:generated-rules:end
    }
}