<?php

namespace Modules\Core\Http\Requests\Access\Users;

use Illuminate\Foundation\Http\FormRequest;

class UsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // @asasflow:generated-rules:start
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            return [
                'firstName' => ['required', 'string', 'max:100'],
                'lastName' => ['required', 'string', 'max:100'],
                'email' => ['required', 'string', 'min:5', 'max:255', 'email', 'regex:/^^[^@\s]+@[^@\s]+\.[^@\s]+$$/u'],
                'site_id' => ['required', 'integer'],
            ];
        }

        return [
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'min:5', 'max:255', 'email', 'regex:/^^[^@\s]+@[^@\s]+\.[^@\s]+$$/u'],
            'password' => ['nullable', 'string', 'min:8'],
            'site_id' => ['required', 'integer'],
        ];
        // @asasflow:generated-rules:end
    }
}