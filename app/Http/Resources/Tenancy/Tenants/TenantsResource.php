<?php

namespace Modules\Core\Http\Resources\Tenancy\Tenants;

use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantEntitlementService;
use Bitsnio\AsasFlow\Foundation\Support\DateFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Core\Models\Users;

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
            'admin_user' => $this->when(
                array_key_exists('resolved_admin_user', $this->resource->getAttributes()),
                function (): ?array {
                    $user = $this->resource->getAttribute('resolved_admin_user');
                    if (! $user instanceof Users) {
                        return null;
                    }

                    return [
                        'id' => $user->id,
                        'firstName' => $user->firstName,
                        'lastName' => $user->lastName,
                        'full_name' => trim(($user->firstName ?? '') . ' ' . ($user->lastName ?? '')),
                        'email' => $user->email,
                        'site_id' => $user->site_id,
                        'site' => $user->site?->name,
                        'roles' => $user->roles->pluck('name')->values()->all(),
                        'email_verified_at' => DateFormatter::dateTime($user->email_verified_at),
                        'created_at' => DateFormatter::dateTime($user->created_at),
                    ];
                }
            ),
        ];
    }
}
