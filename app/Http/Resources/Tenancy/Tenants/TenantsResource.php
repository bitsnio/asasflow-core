<?php

namespace Modules\Core\Http\Resources\Tenancy\Tenants;

use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantEntitlementService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
        // @asasflow:generated-fields:start
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'email' => $this->email,
            'contact_number' => $this->contact_number,
            'domain' => $this->domain,
            'database' => $this->database,
            'plan' => $this->plan,
            'valid_until' => \Bitsnio\AsasFlow\Foundation\Support\DateFormatter::date($this->valid_until),
            'max_users' => $this->max_users,
            'max_sites' => $this->max_sites ?? 1,
            'allowed_modules' => $this->allowed_modules,
            'allowed_menus' => $this->allowed_menus,
            'address' => $this->address,
            'location_coordinates' => $this->location_coordinates,
            'is_active' => $this->is_active,
        // @asasflow:generated-fields:end
            'is_expired' => method_exists($this->resource, 'isExpired') ? $this->resource->isExpired() : false,
            'active_users_count' => app(TenantEntitlementService::class)->activeUserCount($this->resource),
            'active_sites_count' => app(TenantEntitlementService::class)->activeSiteCount($this->resource),
        ];
    }
}
