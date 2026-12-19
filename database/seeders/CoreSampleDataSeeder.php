<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantContext;
use Bitsnio\AsasFlow\Foundation\Database\Concerns\TargetsTenant;
use Bitsnio\AsasFlow\Foundation\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Database\Factories\SitesFactory;
use Modules\Core\Models\Sites;
use Modules\Core\Models\Users;

class CoreSampleDataSeeder extends Seeder
{
    use TargetsTenant;

    /**
     * Seed 1 primary Site (reusing an existing site if present) and unscoped internal staff Users
     * for the target tenant. Additional sites can be created by the tenant as allowed by `max_sites`.
     *
     * Requires an explicit target tenant (`--tenant=<id|slug>` or `$tenant` argument).
     */
    public function run(int|string|null $tenant = null): void
    {
        $this->withTargetTenant($tenant, function (Tenant $resolvedTenant): void {
            // Ensure operational roles exist for this tenant if CoreSampleDataSeeder is run standalone
            $expectedRole = CoreRolesSeeder::roleNameForTenant($resolvedTenant, 'business-manager');
            $hasRoles = Role::withoutTenantScopes()
                ->where('name', $expectedRole)
                ->where('guard_name', 'api')
                ->exists();

            if (! $hasRoles) {
                $this->callWith(CoreRolesSeeder::class, ['tenant' => $resolvedTenant->id]);
            }

            DB::transaction(function () use ($resolvedTenant): void {
                $tenant = $resolvedTenant;
                $domain = (string) ($tenant->domain ?: ($tenant->slug . '.localhost'));

                // 1. Reuse existing primary site or create ONLY 1 primary site (respects default max_sites = 1)
                $primarySite = Sites::withoutTenantScopes()
                    ->where('tenant_id', $tenant->id)
                    ->orderBy('id')
                    ->first();

                if (! $primarySite) {
                    $primarySite = SitesFactory::new()
                        ->forTenant($tenant->id)
                        ->create([
                            'code'      => 'HQ',
                            'name'      => $tenant->name . ' HQ',
                            'phone'     => $tenant->contact_number ?: '+966-11-555-2001',
                            'email'     => $tenant->email ?: ('hq@' . $domain),
                            'address'   => 'Headquarters',
                            'is_active' => true,
                        ]);
                }

                TenantContext::setSiteId($primarySite->id);

                // 2. Seed unscoped internal tenant staff logins (password: password123)
                $staffUsers = [
                    [
                        'role'      => 'business-manager',
                        'firstName' => 'Tariq',
                        'lastName'  => 'Business',
                        'email'     => 'business@' . $domain,
                    ],
                    [
                        'role'      => 'dispatcher',
                        'firstName' => 'Omar',
                        'lastName'  => 'Dispatcher',
                        'email'     => 'dispatcher@' . $domain,
                    ],
                    [
                        'role'      => 'field-ops-reviewer',
                        'firstName' => 'Faisal',
                        'lastName'  => 'FieldOps',
                        'email'     => 'fieldops@' . $domain,
                    ],
                    [
                        'role'      => 'receivables-officer',
                        'firstName' => 'Nadia',
                        'lastName'  => 'Receivables',
                        'email'     => 'receivables@' . $domain,
                    ],
                    [
                        'role'      => 'payables-officer',
                        'firstName' => 'Bilal',
                        'lastName'  => 'Payables',
                        'email'     => 'payables@' . $domain,
                    ],
                ];

                foreach ($staffUsers as $staff) {
                    $user = Users::withoutTenantScopes()->updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'email'     => $staff['email'],
                        ],
                        [
                            'site_id'   => $primarySite->id,
                            'firstName' => $staff['firstName'],
                            'lastName'  => $staff['lastName'],
                            'password'  => Hash::make('password123'),
                        ]
                    );

                    if ($user->email_verified_at === null) {
                        $user->forceFill(['email_verified_at' => now()])->save();
                    }

                    // Ensure staff remain unscoped within their tenant
                    $user->clearEntityScopes();

                    $roleName = CoreRolesSeeder::roleNameForTenant($tenant, $staff['role']);
                    Permission::assignRoleToUsers($roleName, $user->id, true, 'api');
                }
            });
        });
    }
}
