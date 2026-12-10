<?php

namespace Modules\Core\Http\Requests\Access\Permissions;

use Illuminate\Foundation\Http\FormRequest;

class PermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // @asasflow:generated-rules:start
        return [];
        // @asasflow:generated-rules:end
    }
}