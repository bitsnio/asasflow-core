<?php

namespace Modules\Core\Http\Requests\Tenancy\Tenants;

use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Foundation\Http\Traits\HandlesApiValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantsRequest extends FormRequest
{
    use HandlesApiValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        foreach (['allowed_modules', 'allowed_menus'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $raw = $this->input($field);

            if ($raw === null || $raw === '') {
                $merged[$field] = [];

                continue;
            }

            if (is_array($raw)) {
                $normalized = [];

                foreach ($raw as $item) {
                    $value = is_array($item) && array_key_exists('value', $item)
                        ? $item['value']
                        : $item;

                    if (is_string($value) && trim($value) !== '') {
                        $normalized[] = trim($value);
                    }
                }

                $merged[$field] = array_values(array_unique($normalized));
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        $tenantId = $this->resolveCurrentTenantId();
        $slugUniqueRule = Rule::unique('asasflow_tenants', 'slug');
        if ($tenantId !== null) {
            $slugUniqueRule->ignore($tenantId);
        }

        // @asasflow:generated-rules:start
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/u', $slugUniqueRule],
            'email' => ['required', 'string', 'max:255', 'email'],
            'contact_number' => ['required', 'string', 'min:10', 'max:50'],
            'domain' => ['nullable', 'string', 'max:255'],
            'database' => ['nullable', 'string', 'max:100'],
            'plan' => ['nullable', 'string', 'in:basic,standard,pro,enterprise'],
            'valid_until' => ['nullable', 'date'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_sites' => ['nullable', 'integer', 'min:1'],
            'allowed_modules' => ['nullable', 'array'],
            'allowed_modules.*' => ['string'],
            'allowed_menus' => ['nullable', 'array'],
            'allowed_menus.*' => ['string'],
            'address' => ['nullable', 'array'],
            'address.street_address' => ['nullable', 'string'],
            'address.city' => ['nullable', 'string'],
            'address.state' => ['nullable', 'string'],
            'address.postal_code' => ['nullable', 'string'],
            'location_coordinates' => ['nullable', 'array'],
            'location_coordinates.latitude' => ['nullable', 'numeric'],
            'location_coordinates.longitude' => ['nullable', 'numeric'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            return $rules;
        }

        return array_merge($rules, [
            'admin_user' => ['required', 'array'],
            'admin_user.first_name' => ['nullable', 'string', 'max:100'],
            'admin_user.last_name' => ['nullable', 'string', 'max:100'],
            'admin_user.email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_user.password' => ['required', 'string', 'min:8'],
            'admin_user.password_confirmation' => ['required', 'string', 'same:admin_user.password'],
        ]);
        // @asasflow:generated-rules:end
    }

    protected function resolveCurrentTenantId(): ?int
    {
        $routeTenant = $this->route('tenant');

        if ($routeTenant instanceof Tenant) {
            return (int) $routeTenant->getKey();
        }

        if (is_numeric($routeTenant)) {
            return (int) $routeTenant;
        }

        if (is_string($routeTenant) && trim($routeTenant) !== '') {
            $id = Tenant::query()->where('slug', trim($routeTenant))->value('id');

            return $id !== null ? (int) $id : null;
        }

        return null;
    }
}
