<?php

namespace Modules\Core\Http\Controllers\Tenancy\Tenants;

use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Foundation\Http\Traits\JsonResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Http\Requests\Tenancy\Tenants\TenantsRequest;
use Modules\Core\Http\Resources\Tenancy\Tenants\TenantsResource;

class TenantsController extends Controller
{
    use JsonResponseTrait;

    public function index(): JsonResponse
    {
        $items = $this->paginateQuery(
            Tenant::query(),
            15
        );

        return $this->paginatedResponse(
            TenantsResource::collection($items),
            'Tenants retrieved successfully.'
        );
    }

    public function store(TenantsRequest $request): JsonResponse
    {
        $data = $request->validated();
        if (! isset($data['max_sites']) || $data['max_sites'] === null || (int) $data['max_sites'] < 1) {
            $data['max_sites'] = (int) config('asasflow.tenancy.default_max_sites', 1);
        }

        $item = Tenant::create($data);

        return $this->createdResponse(
            new TenantsResource($item),
            'Tenant created successfully.'
        );
    }

    public function show($tenant): JsonResponse
    {
        $item = is_numeric($tenant)
            ? Tenant::findOrFail((int) $tenant)
            : Tenant::where('slug', $tenant)->firstOrFail();

        return $this->successResponse(
            new TenantsResource($item),
            'Tenant retrieved successfully.'
        );
    }

    public function update(
        TenantsRequest $request,
        $tenant
    ): JsonResponse {
        $item = is_numeric($tenant)
            ? Tenant::findOrFail((int) $tenant)
            : Tenant::where('slug', $tenant)->firstOrFail();

        $item->update(
            $request->validated()
        );

        return $this->successResponse(
            new TenantsResource($item),
            'Tenant updated successfully.'
        );
    }

    public function destroy($tenant): JsonResponse
    {
        $item = is_numeric($tenant)
            ? Tenant::findOrFail((int) $tenant)
            : Tenant::where('slug', $tenant)->firstOrFail();

        $item->delete();

        return $this->successResponse(
            null,
            'Tenant deleted successfully.'
        );
    }

    public function activate(Request $request): JsonResponse
    {
        $tenant = Tenant::findOrFail($request->input('id'));
        $tenant->update(['is_active' => true]);

        return $this->successResponse(
            new TenantsResource($tenant),
            'Tenant activated successfully.'
        );
    }

    public function suspend(Request $request): JsonResponse
    {
        $tenant = Tenant::findOrFail($request->input('id'));
        $tenant->update(['is_active' => false]);

        return $this->successResponse(
            new TenantsResource($tenant),
            'Tenant suspended successfully.'
        );
    }

    /**
     * Resolve custom schema model data for editing a Tenant (formats multi-select option arrays).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function resolveSchema(int|string|null $id, array $context = []): array
    {
        $tenant = is_numeric($id)
            ? Tenant::findOrFail((int) $id)
            : Tenant::where('slug', (string) $id)->firstOrFail();

        $allowedModules = array_map(
            static fn (string $mod): array => ['label' => $mod, 'value' => $mod],
            array_values(array_filter(
                array_map(static fn ($item) => is_array($item) ? ($item['value'] ?? null) : $item, (array) ($tenant->allowed_modules ?? [])),
                static fn ($v): bool => is_string($v) && trim($v) !== ''
            ))
        );

        $menuDropdown = app(\Bitsnio\AsasFlow\Foundation\Http\Dropdown\DropdownService::class)
            ->resolve('menus', 'label', 'value', ['include_landlord' => true]);
        $menuLabels = [];
        foreach ((array) ($menuDropdown['data'] ?? []) as $option) {
            if (is_array($option) && isset($option['value'])) {
                $menuLabels[strtolower((string) $option['value'])] = (string) ($option['label'] ?? $option['value']);
            }
        }

        $allowedMenus = array_map(
            static function (string $key) use ($menuLabels): array {
                return [
                    'label' => $menuLabels[strtolower($key)] ?? $key,
                    'value' => $key,
                ];
            },
            array_values(array_filter(
                array_map(static fn ($item) => is_array($item) ? ($item['value'] ?? null) : $item, (array) ($tenant->allowed_menus ?? [])),
                static fn ($v): bool => is_string($v) && trim($v) !== ''
            ))
        );

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'email' => $tenant->email,
            'contact_number' => $tenant->contact_number,
            'domain' => $tenant->domain,
            'database' => $tenant->database,
            'plan' => $tenant->plan ?? 'basic',
            'valid_until' => $tenant->valid_until?->toDateString(),
            'max_users' => $tenant->max_users,
            'max_sites' => $tenant->max_sites ?? 1,
            'allowed_modules' => $allowedModules,
            'allowed_menus' => $allowedMenus,
            'address' => $tenant->address ?? [
                'street_address' => '',
                'city' => '',
                'state' => '',
                'postal_code' => '',
            ],
            'location_coordinates' => $tenant->location_coordinates ?? [
                'latitude' => null,
                'longitude' => null,
            ],
            'is_active' => (bool) $tenant->is_active,
        ];
    }
}
