<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Features\Tenancy\Models\TenantDomain;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantContext;
use Bitsnio\AsasFlow\Foundation\Database\Concerns\TargetsTenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Models\Sites;
use Modules\Core\Models\Users;

class CoreTenantBootstrapSeeder extends Seeder
{
    use TargetsTenant;

    /**
     * Production-safe onboarding seeder for a newly created tenant (ZERO demo records):
     *
     * 1. Seeds the tenant's operational roles via CoreRolesSeeder (filtered to tenant entitlements).
     * 2. Ensures a verified primary TenantDomain exists for the tenant.
     * 3. Creates 1 primary HQ Site (`HQ`).
     * 4. Creates 1 initial Business Manager login (`admin@<tenant-domain>` / `password123`).
     */
    public function run(int|string|null $tenant = null): void
    {
        $this->withTargetTenant($tenant, function (Tenant $resolvedTenant): void {
            // 1. Seed tenant operational roles first
            $this->callWith(CoreRolesSeeder::class, ['tenant' => $resolvedTenant->id]);

            DB::transaction(function () use ($resolvedTenant): void {
                $domain = (string) ($resolvedTenant->domain ?: ($resolvedTenant->slug . '.localhost'));

                // 2. Ensure verified primary domain exists
                TenantDomain::updateOrCreate(
                    ['domain' => $domain],
                    [
                        'tenant_id'   => $resolvedTenant->id,
                        'is_primary'  => true,
                        'is_verified' => true,
                    ]
                );

                // 3. Create 1 primary HQ site
                $hqSite = Sites::withoutTenantScopes()->updateOrCreate(
                    [
                        'tenant_id' => $resolvedTenant->id,
                        'code'      => 'HQ',
                    ],
                    [
                        'name'      => $resolvedTenant->name . ' HQ',
                        'phone'     => $resolvedTenant->contact_number ?: '+966-11-000-0001',
                        'email'     => $resolvedTenant->email ?: ('hq@' . $domain),
                        'address'   => 'Headquarters',
                        'is_active' => true,
                    ]
                );

                TenantContext::setSiteId($hqSite->id);

                // 4. Create 1 initial Business Manager account for the tenant
                $adminEmail = 'admin@' . $domain;
                $user = Users::withoutTenantScopes()->updateOrCreate(
                    [
                        'tenant_id' => $resolvedTenant->id,
                        'email'     => $adminEmail,
                    ],
                    [
                        'site_id'   => $hqSite->id,
                        'firstName' => $resolvedTenant->name,
                        'lastName'  => 'Manager',
                        'password'  => Hash::make('password123'),
                    ]
                );

                if ($user->email_verified_at === null) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                $user->clearEntityScopes();

                $roleName = CoreRolesSeeder::roleNameForTenant($resolvedTenant, 'business-manager');
                Permission::assignRoleToUsers($roleName, $user->id, true, 'api');
            });
        });
    }
}
