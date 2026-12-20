<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Bitsnio\AsasFlow\Facades\Menu;
use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Features\Tenancy\Models\TenantDomain;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantContext;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantEntitlementService;
use Bitsnio\AsasFlow\Foundation\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Models\Sites;
use Modules\Core\Models\Users;

class TenantOnboardingService
{
    /**
     * Provision a tenant's initial primary domain (if set), 1 primary HQ site,
     * collision-safe tenant admin role (strictly excluding platform landlord permissions),
     * and verified administrator login inside a single transaction.
     *
     * @param  array{firstName?: ?string, lastName?: ?string, email: string, password: string}  $adminData
     * @return array{user: Users, role: Role, site: Sites}
     */
    public function provisionInitialAdmin(Tenant $tenant, array $adminData): array
    {
        $previousTenant = TenantContext::getCurrentTenant();
        $previousTenantId = TenantContext::getTenantId();
        $previousSiteId = TenantContext::getSiteId();

        try {
            return DB::transaction(function () use ($tenant, $adminData): array {
                TenantContext::setTenant($tenant);

                $domain = (string) ($tenant->domain ?: ($tenant->slug . '.localhost'));

                // 1. Ensure primary verified domain exists when tenant specifies a domain
                if (! empty($tenant->domain)) {
                    TenantDomain::updateOrCreate(
                        ['domain' => $domain],
                        [
                            'tenant_id' => $tenant->id,
                            'is_primary' => true,
                            'is_verified' => true,
                        ]
                    );
                }

                // 2. Reuse existing site or create 1 primary HQ site (respects max_sites)
                $hqSite = Sites::withoutTenantScopes()
                    ->where('tenant_id', $tenant->id)
                    ->orderBy('id')
                    ->first();

                if (! $hqSite) {
                    $hqSite = Sites::create([
                        'tenant_id' => $tenant->id,
                        'code' => 'HQ',
                        'name' => $tenant->name . ' HQ',
                        'phone' => $tenant->contact_number ?: null,
                        'email' => $tenant->email ?: null,
                        'address' => is_array($tenant->address)
                            ? implode(', ', array_filter([
                                $tenant->address['street_address'] ?? null,
                                $tenant->address['city'] ?? null,
                                $tenant->address['state'] ?? null,
                            ]))
                            : 'Headquarters',
                        'is_active' => true,
                    ]);
                }

                TenantContext::setSiteId($hqSite->id);

                // 3. Build all non-landlord permissions allowed by this tenant's entitlements
                Permission::syncPermissions();

                $allPermissions = array_values(array_unique(
                    array_column(Permission::getAllPermissions(null, false), 'name')
                ));

                $entitlements = app(TenantEntitlementService::class);
                $grantablePermissions = array_values(array_filter(
                    $allPermissions,
                    static fn (string $perm): bool => ! $entitlements->isLandlordOnlyPermission($perm)
                        && $tenant->allowsPermission($perm)
                ));

                // 4. Create or update collision-safe tenant admin role
                $roleName = $this->resolveTenantAdminRoleName($tenant);
                $role = Role::withoutTenantScopes()
                    ->withTrashed()
                    ->where('name', $roleName)
                    ->where('guard_name', 'api')
                    ->first();

                if ($role) {
                    if ($role->trashed()) {
                        $role->restore();
                    }
                    $role->update([
                        'tenant_id' => $tenant->id,
                        'description' => "Administrator role for {$tenant->name} with all tenant-entitled permissions (excludes platform tenancy management).",
                        'is_active' => true,
                    ]);
                } else {
                    $role = Role::create([
                        'tenant_id' => $tenant->id,
                        'name' => $roleName,
                        'guard_name' => 'api',
                        'description' => "Administrator role for {$tenant->name} with all tenant-entitled permissions (excludes platform tenancy management).",
                        'is_active' => true,
                    ]);
                }

                $permissionModels = \Bitsnio\AsasFlow\Foundation\Models\Permission::query()
                    ->whereIn('name', $grantablePermissions)
                    ->where('guard_name', 'api')
                    ->get();
                $role->syncPermissions($permissionModels);

                // 5. Create verified initial admin user for this tenant
                $firstName = trim((string) ($adminData['firstName'] ?? '')) ?: $tenant->name;
                $lastName = trim((string) ($adminData['lastName'] ?? '')) ?: 'Admin';

                $user = Users::create([
                    'tenant_id' => $tenant->id,
                    'site_id' => $hqSite->id,
                    'firstName' => $firstName,
                    'lastName' => $lastName,
                    'email' => trim((string) $adminData['email']),
                    'password' => Hash::make((string) $adminData['password']),
                    'email_verified_at' => now(),
                ]);

                $user->clearEntityScopes();
                $user->syncRoles([$role]);
                Menu::clearUserMenuCache($user->id);

                // Record the initial admin user ID in tenant settings (no migration needed)
                $settings = is_array($tenant->settings) ? $tenant->settings : [];
                $settings['initial_admin_user_id'] = $user->id;
                $tenant->forceFill(['settings' => $settings])->save();

                return [
                    'user' => $user,
                    'role' => $role,
                    'site' => $hqSite,
                ];
            });
        } finally {
            TenantContext::reset();
            if ($previousTenant !== null) {
                TenantContext::setTenant($previousTenant);
            } elseif ($previousTenantId !== null) {
                TenantContext::setTenantId($previousTenantId);
            }
            if ($previousSiteId !== null) {
                TenantContext::setSiteId($previousSiteId);
            }
        }
    }

    protected function resolveTenantAdminRoleName(Tenant $tenant): string
    {
        $baseName = 'admin';
        $existing = Role::withoutTenantScopes()
            ->withTrashed()
            ->where('name', $baseName)
            ->where('guard_name', 'api')
            ->first();

        if (! $existing || (int) $existing->tenant_id === (int) $tenant->id) {
            return $baseName;
        }

        return $tenant->slug . '-admin';
    }

    /**
     * Resolve the initial / primary admin user for a tenant in a role-name-agnostic,
     * cross-tenant-safe manner:
     *  1. Tracked `settings.initial_admin_user_id` recorded during tenant onboarding.
     *  2. Earliest user in the tenant holding the tenant's first created role.
     *  3. Earliest user in the tenant with any assigned role.
     *  4. Earliest user belonging to the tenant.
     */
    public function resolvePrimaryAdminUser(Tenant $tenant): ?Users
    {
        return TenantContext::withoutScoping(function () use ($tenant): ?Users {
            $baseQuery = static fn () => Users::query()
                ->with(['roles:id,name', 'site:id,code,name'])
                ->where('tenant_id', $tenant->id);

            // 1. Tracked initial admin user ID recorded during onboarding
            $trackedId = is_array($tenant->settings) ? ($tenant->settings['initial_admin_user_id'] ?? null) : null;
            if (is_numeric($trackedId)) {
                $trackedUser = $baseQuery()->whereKey((int) $trackedId)->first();
                if ($trackedUser !== null) {
                    return $trackedUser;
                }
            }

            // 2. Earliest user holding the tenant's first created role
            $firstTenantRole = Role::query()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->first();

            if ($firstTenantRole !== null) {
                $firstRoleUser = $baseQuery()
                    ->whereHas('roles', static fn ($q) => $q->where('roles.id', $firstTenantRole->id))
                    ->orderBy('id')
                    ->first();

                if ($firstRoleUser !== null) {
                    return $firstRoleUser;
                }
            }

            // 3. Earliest user in the tenant with any assigned role
            $anyRoleUser = $baseQuery()
                ->whereHas('roles')
                ->orderBy('id')
                ->first();

            if ($anyRoleUser !== null) {
                return $anyRoleUser;
            }

            // 4. Fallback to the earliest user in the tenant
            return $baseQuery()->orderBy('id')->first();
        });
    }
}
