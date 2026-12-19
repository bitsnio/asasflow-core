<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Features\Tenancy\Models\TenantDomain;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantContext;
use Bitsnio\AsasFlow\Foundation\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Models\Users;

class CreateSuperAdminSeeder extends Seeder
{
    /**
     * Platform-level bootstrap seeder (run ONCE without --tenant):
     *
     * 1. Ensures the platform landlord tenant (`primary`) and verified domain exist
     *    so the super-admin can authenticate via JWT/tenancy middleware.
     * 2. Syncs all module permissions defined across discovered modules.
     * 3. Creates the `super-admin` role granted ONLY Tenant Management permissions
     *    (`core.tenancy.tenants.*` & `core.tenancy.tenant-domains.*`).
     * 4. Creates the bootstrap System Super Admin (`admin@primary.localhost` / `password123`).
     *
     * Does NOT create business operational roles, sites, or sample business data.
     */
    public function run(): void
    {
        $hadTenantContext = TenantContext::getCurrentTenant() !== null || TenantContext::getTenantId() !== null;

        try {
            DB::transaction(function () {
                $tenant = Tenant::updateOrCreate(
                    ['slug' => 'primary'],
                    [
                        'name'           => 'Platform Landlord',
                        'email'          => 'admin@primary.localhost',
                        'contact_number' => '+966-11-000-0000',
                        'domain'         => 'primary.localhost',
                        'database'       => null,
                        'settings'       => [
                            'timezone' => 'UTC',
                            'currency' => 'SAR',
                        ],
                        'plan'           => 'enterprise',
                        'valid_until'    => null,
                        'max_users'      => null,
                        'max_sites'      => 1,
                        'allowed_modules' => null,
                        'allowed_menus'  => null,
                        'is_active'      => true,
                    ]
                );

                TenantContext::setTenant($tenant);

                $domainName = (string) ($tenant->domain ?: 'primary.localhost');

                TenantDomain::updateOrCreate(
                    ['domain' => $domainName],
                    [
                        'tenant_id'   => $tenant->id,
                        'is_primary'  => true,
                        'is_verified' => true,
                    ]
                );

                // Sync every permission defined across all discovered modules
                Permission::syncPermissions();

                $allPermissionNames = array_values(array_unique(
                    array_column(Permission::getAllPermissions(null, false), 'name')
                ));

                // Super-admin is strictly limited to Tenant & Tenant Domain management
                $tenantManagementPermissions = array_values(array_intersect(
                    [
                        'core.tenancy.tenants.view',
                        'core.tenancy.tenants.create',
                        'core.tenancy.tenants.update',
                        'core.tenancy.tenants.delete',
                        'core.tenancy.tenants.activate',
                        'core.tenancy.tenants.suspend',
                        'core.tenancy.tenant-domains.view',
                        'core.tenancy.tenant-domains.create',
                        'core.tenancy.tenant-domains.update',
                        'core.tenancy.tenant-domains.delete',
                        'core.tenancy.tenant-domains.verify',
                    ],
                    $allPermissionNames
                ));

                $superAdminRole = Role::withoutTenantScopes()
                    ->withTrashed()
                    ->where('name', 'super-admin')
                    ->where('guard_name', 'api')
                    ->first();

                if ($superAdminRole) {
                    if ($superAdminRole->trashed()) {
                        $superAdminRole->restore();
                    }
                    $superAdminRole->update([
                        'tenant_id'   => $tenant->id,
                        'description' => 'Platform Super Administrator restricted strictly to creating and managing tenants and tenant domains.',
                        'is_active'   => true,
                    ]);
                } else {
                    $superAdminRole = Role::create([
                        'tenant_id'   => $tenant->id,
                        'name'        => 'super-admin',
                        'guard_name'  => 'api',
                        'description' => 'Platform Super Administrator restricted strictly to creating and managing tenants and tenant domains.',
                        'is_active'   => true,
                    ]);
                }

                Permission::assignPermissionsToRole($superAdminRole->id, $tenantManagementPermissions, true, 'api');

                $admin = Users::withoutTenantScopes()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'email'     => 'admin@' . $domainName,
                    ],
                    [
                        'site_id'   => null,
                        'firstName' => 'System',
                        'lastName'  => 'Admin',
                        'password'  => Hash::make('password123'),
                    ]
                );

                if ($admin->email_verified_at === null) {
                    $admin->forceFill(['email_verified_at' => now()])->save();
                }

                $admin->clearEntityScopes();

                Permission::assignRoleToUsers($superAdminRole->id, $admin->id, true, 'api');
            });
        } finally {
            if (! $hadTenantContext) {
                TenantContext::reset();
            }
        }
    }
}
