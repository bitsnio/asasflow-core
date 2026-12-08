<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Database\Factories\SitesFactory;
use Modules\Core\Models\Sites;
use Modules\Core\Models\Users;

class CoreSampleDataSeeder extends Seeder
{
    /**
     * Seed sample regional Sites/Branches and unscoped internal staff Users for the active tenant.
     */
    public function run(): void
    {
        $hadTenantContext = TenantContext::getCurrentTenant() !== null || TenantContext::getTenantId() !== null;

        try {
            DB::transaction(function () {
                $tenant = CoreRolesSeeder::resolveTenant();

                if (! $tenant) {
                    $this->call(InitialCoreSeeder::class);
                    $tenant = CoreRolesSeeder::resolveTenant();
                }

                TenantContext::setTenant($tenant);
                $domain = (string) ($tenant->domain ?: ($tenant->slug . '.localhost'));

                // 1. Seed regional tenant sites
                $sampleSites = [
                    [
                        'code'      => 'RUH-HQ',
                        'name'      => 'Riyadh Operations Center',
                        'phone'     => '+966-11-555-2001',
                        'email'     => 'riyadh@' . $domain,
                        'address'   => 'Olaya Towers, King Fahd Road, Riyadh',
                        'is_active' => true,
                    ],
                    [
                        'code'      => 'JED-BR',
                        'name'      => 'Jeddah Regional Branch',
                        'phone'     => '+966-12-555-2002',
                        'email'     => 'jeddah@' . $domain,
                        'address'   => 'Corniche Business Park, Jeddah',
                        'is_active' => true,
                    ],
                    [
                        'code'      => 'DMM-BR',
                        'name'      => 'Dammam Eastern Hub',
                        'phone'     => '+966-13-555-2003',
                        'email'     => 'dammam@' . $domain,
                        'address'   => 'King Saud Street, Dammam',
                        'is_active' => true,
                    ],
                ];

                $sites = [];

                foreach ($sampleSites as $siteData) {
                    $existing = Sites::withoutTenantScopes()
                        ->where('tenant_id', $tenant->id)
                        ->where('code', $siteData['code'])
                        ->first();

                    $sites[] = $existing ?? SitesFactory::new()
                        ->forTenant($tenant->id)
                        ->create($siteData);
                }

                $primarySite = $sites[0];
                TenantContext::setSiteId($primarySite->id);

                // 2. Seed unscoped internal tenant staff logins (password: password123)
                $staffUsers = [
                    [
                        'role'      => 'business-manager',
                        'firstName' => 'Tariq',
                        'lastName'  => 'Business',
                        'email'     => 'business@' . $domain,
                        'site_id'   => $sites[0]->id,
                    ],
                    [
                        'role'      => 'dispatcher',
                        'firstName' => 'Omar',
                        'lastName'  => 'Dispatcher',
                        'email'     => 'dispatcher@' . $domain,
                        'site_id'   => $sites[0]->id,
                    ],
                    [
                        'role'      => 'field-ops-reviewer',
                        'firstName' => 'Faisal',
                        'lastName'  => 'FieldOps',
                        'email'     => 'fieldops@' . $domain,
                        'site_id'   => $sites[1]->id,
                    ],
                    [
                        'role'      => 'receivables-officer',
                        'firstName' => 'Nadia',
                        'lastName'  => 'Receivables',
                        'email'     => 'receivables@' . $domain,
                        'site_id'   => $sites[0]->id,
                    ],
                    [
                        'role'      => 'payables-officer',
                        'firstName' => 'Bilal',
                        'lastName'  => 'Payables',
                        'email'     => 'payables@' . $domain,
                        'site_id'   => $sites[2]->id,
                    ],
                ];

                foreach ($staffUsers as $staff) {
                    $user = Users::withoutTenantScopes()->updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'email'     => $staff['email'],
                        ],
                        [
                            'site_id'   => $staff['site_id'],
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
        } finally {
            if (! $hadTenantContext) {
                TenantContext::reset();
            }
        }
    }
}
