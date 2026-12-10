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
use Modules\Core\Models\Sites;
use Modules\Core\Models\Users;

class InitialCoreSeeder extends Seeder
{
    /**
     * Production-safe bootstrap seeder:
     * 1. Syncs all module permissions and ensures the global `super-admin` role exists.
     * 2. Creates the initial landlord/primary Tenant, verified TenantDomain, HQ Site,
     *    and System Super Admin user (unless a specific --tenant context is already active).
     */
    public function run(): void
    {
        $hadTenantContext = TenantContext::getCurrentTenant() !== null || TenantContext::getTenantId() !== null;

        try {
            DB::transaction(function () use ($hadTenantContext) {
                $tenant = TenantContext::getCurrentTenant();

                if (! $tenant && TenantContext::getTenantId() !== null) {
                    $tenant = Tenant::find(TenantContext::getTenantId());
                }

                if (! $tenant) {
                    $tenant = Tenant::updateOrCreate(
                        ['slug' => 'primary'],
                        [
                            'name'      => 'Primary Organization',
                            'domain'    => 'primary.localhost',
                            'database'  => null,
                            'settings'  => [
                                'timezone' => 'UTC',
                                'currency' => 'SAR',
                            ],
                            'plan'      => 'enterprise',
                            'is_active' => true,
                        ]
                    );

                    TenantContext::setTenant($tenant);
                }

                // Ensure a verified TenantDomain exists for the tenant
                $domainName = (string) ($tenant->domain ?: ($tenant->slug . '.localhost'));
                TenantDomain::updateOrCreate(
                    ['domain' => $domainName],
                    [
                        'tenant_id'   => $tenant->id,
                        'is_primary'  => true,
                        'is_verified' => true,
                    ]
                );

                // Ensure at least one primary HQ site exists for this tenant
                $site = Sites::withoutTenantScopes()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'code'      => 'HQ',
                    ],
                    [
                        'name'      => $tenant->name . ' HQ',
                        'phone'     => '+966-11-000-0001',
                        'email'     => 'hq@' . $domainName,
                        'address'   => '100 King Fahd Road, Headquarters',
                        'is_active' => true,
                    ]
                );

                TenantContext::setSiteId($site->id);

                // Sync every permission defined across all discovered modules
                Permission::syncPermissions();

                $allPermissionNames = array_values(array_unique(
                    array_column(Permission::getAllPermissions(null, false), 'name')
                ));

                // Ensure the global super-admin role exists (only super-admin manages tenants)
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
                        'description' => 'Platform Super Administrator with unrestricted access across all modules and tenants.',
                        'is_active'   => true,
                    ]);
                } else {
                    $superAdminRole = Role::create([
                        'tenant_id'   => $tenant->id,
                        'name'        => 'super-admin',
                        'guard_name'  => 'api',
                        'description' => 'Platform Super Administrator with unrestricted access across all modules and tenants.',
                        'is_active'   => true,
                    ]);
                }

                Permission::assignPermissionsToRole($superAdminRole->id, $allPermissionNames, true, 'api');

                // Create the bootstrap System Super Admin on initial production deploy (when not targeting another tenant)
                if (! $hadTenantContext) {
                    $admin = Users::withoutTenantScopes()->updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'email'     => 'admin@' . $domainName,
                        ],
                        [
                            'site_id'   => $site->id,
                            'firstName' => 'System',
                            'lastName'  => 'Admin',
                            'password'  => Hash::make('password123'),
                        ]
                    );

                    if ($admin->email_verified_at === null) {
                        $admin->forceFill(['email_verified_at' => now()])->save();
                    }

                    Permission::assignRoleToUsers($superAdminRole->id, $admin->id, true, 'api');
                }
            });
        } finally {
            if (! $hadTenantContext) {
                TenantContext::reset();
            }
        }
    }
}
