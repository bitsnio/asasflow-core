<?php

namespace Modules\Core\Http\Requests\Access\Roles;

use Illuminate\Foundation\Http\FormRequest;

class RolesRequest extends FormRequest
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
            'description' => ['nullable', 'string'],
            'modules' => ['required', 'string'],
            'permissions' => ['required', 'string'],
            'except' => ['nullable', 'string'],
        ];
        // @asasflow:generated-rules:end
    }
}