<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Features\Tenancy\Services\TenantContext;
use Bitsnio\AsasFlow\Foundation\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CoreRolesSeeder extends Seeder
{
    /**
     * Production-safe tenant role seeder (creates ONLY roles, zero demo users).
     *
     * Respects TenantContext (--tenant=<id|slug>) so you can seed roles cleanly into
     * any production or test tenant without colliding with other tenants.
     */
    public function run(): void
    {
        $hadTenantContext = TenantContext::getCurrentTenant() !== null || TenantContext::getTenantId() !== null;

        try {
            DB::transaction(function () {
                $tenant = self::resolveTenant();

                if (! $tenant) {
                    $this->call(InitialCoreSeeder::class);
                    $tenant = self::resolveTenant();
                }

                TenantContext::setTenant($tenant);

                // Sync every permission defined across all discovered modules
                Permission::syncPermissions();

                $allPermissions = array_values(array_unique(
                    array_column(Permission::getAllPermissions(null, false), 'name')
                ));

                foreach ($this->roleDefinitions($allPermissions) as $baseName => $definition) {
                    $permissions = $this->filterAvailablePermissions($definition['permissions'], $allPermissions);
                    $roleName = self::roleNameForTenant($tenant, $baseName);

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
                            'tenant_id'   => $tenant->id,
                            'description' => $definition['description'],
                            'is_active'   => true,
                        ]);
                    } else {
                        $role = Role::create([
                            'tenant_id'   => $tenant->id,
                            'name'        => $roleName,
                            'guard_name'  => 'api',
                            'description' => $definition['description'],
                            'is_active'   => true,
                        ]);
                    }

                    Permission::assignPermissionsToRole($role->id, $permissions, true, 'api');
                }
            });
        } finally {
            if (! $hadTenantContext) {
                TenantContext::reset();
            }
        }
    }

    /**
     * Resolve the active tenant from TenantContext (--tenant=...) or fall back to primary.
     */
    public static function resolveTenant(): ?Tenant
    {
        $current = TenantContext::getCurrentTenant();
        if ($current instanceof Tenant) {
            return $current;
        }

        $tenantId = TenantContext::getTenantId();
        if ($tenantId !== null) {
            return Tenant::find($tenantId);
        }

        return Tenant::where('slug', 'primary')->first() ?? Tenant::first();
    }

    /**
     * Resolve a collision-safe role name for the given tenant.
     * Uses the clean base name (e.g. 'customer') if unused or already owned by this tenant;
     * otherwise prefixes with the tenant slug (e.g. 'test-customer') to respect Spatie's unique index.
     */
    public static function roleNameForTenant(Tenant $tenant, string $baseName): string
    {
        $existing = Role::withoutTenantScopes()
            ->withTrashed()
            ->where('name', $baseName)
            ->where('guard_name', 'api')
            ->first();

        if (! $existing || (int) $existing->tenant_id === (int) $tenant->id) {
            return $baseName;
        }

        return $tenant->slug . '-' . $baseName;
    }

    /**
     * Define tenant operational roles (no tenant-admin; only super-admin manages tenants).
     *
     * @param  array<int, string>  $allPermissions
     * @return array<string, array{description: string, permissions: array<int, string>}>
     */
    protected function roleDefinitions(array $allPermissions): array
    {
        $vmsAll = array_values(array_filter(
            $allPermissions,
            static fn (string $p): bool => str_starts_with($p, 'vms.')
        ));

        $receivablesAll = array_values(array_filter(
            $allPermissions,
            static fn (string $p): bool => str_starts_with($p, 'receivable.')
        ));

        $payablesAll = array_values(array_filter(
            $allPermissions,
            static fn (string $p): bool => str_starts_with($p, 'payable.')
        ));

        return [
            'business-manager' => [
                'description' => 'Tenant business user: manages sites/users, VMS catalog & vendor contracts, and customer onboarding & contracts.',
                'permissions' => array_values(array_unique(array_merge($vmsAll, [
                    // Tenant sites & user/role/scope assignment (never tenants or tenant-domains)
                    'core.tenancy.sites.view',
                    'core.tenancy.sites.create',
                    'core.tenancy.sites.update',
                    'core.access.users.view',
                    'core.access.users.create',
                    'core.access.users.update',
                    'core.access.users.activate',
                    'core.access.users.deactivate',
                    'core.access.users.assign-roles',
                    'core.access.users.edit-roles',
                    'core.access.users.assign-scope',
                    'core.access.users.reset-password',
                    'core.access.roles.view',
                    'core.configuration.settings.view',
                    // CRM onboarding & agreements
                    'crm.accounts.customers.view',
                    'crm.accounts.customers.create',
                    'crm.accounts.customers.update',
                    'crm.accounts.customers.delete',
                    'crm.accounts.customers.activate',
                    'crm.accounts.customers.suspend',
                    'crm.accounts.customers.create-portal-user',
                    'crm.accounts.customer-locations.view',
                    'crm.accounts.customer-locations.create',
                    'crm.accounts.customer-locations.update',
                    'crm.accounts.customer-locations.delete',
                    'crm.accounts.customer-locations.verify-service-area',
                    'crm.agreements.customer-contracts.view',
                    'crm.agreements.customer-contracts.create',
                    'crm.agreements.customer-contracts.update',
                    'crm.agreements.customer-contracts.delete',
                    'crm.agreements.customer-contracts.lock-services',
                    'crm.agreements.customer-contracts.activate',
                    'crm.agreements.customer-contracts.renew',
                    'crm.agreements.customer-contracts.terminate',
                    'crm.orders.work-orders.view',
                ]))),
            ],

            'dispatcher' => [
                'description' => 'Operations dispatcher: reviews customer work orders, routes & reassigns them to eligible vendors, and tracks execution.',
                'permissions' => [
                    'crm.accounts.customers.view',
                    'crm.accounts.customer-locations.view',
                    'crm.agreements.customer-contracts.view',
                    'crm.orders.work-orders.view',
                    'crm.orders.work-orders.create',
                    'crm.orders.work-orders.update',
                    'crm.orders.work-orders.eligible-services',
                    'crm.orders.work-orders.assign-provider',
                    'crm.orders.work-orders.reassign-provider',
                    'crm.orders.work-orders.cancel',
                    'crm.orders.work-orders.reopen',
                    'vms.catalog.service-categories.view',
                    'vms.catalog.services.view',
                    'vms.catalog.service-areas.view',
                    'vms.catalog.sla-policies.view',
                    'vms.onboarding.vendors.view',
                    'vms.onboarding.vendor-contracts.view',
                    'fieldops.assignments.assigned-jobs.view',
                    'fieldops.execution.service-visits.view',
                    'fieldops.completions.job-completions.view',
                ],
            ],

            'vendor' => [
                'description' => 'Service provider portal user with FieldOps execution rights: views assigned contracts/orders, executes visits & completions, and tracks payouts.',
                'permissions' => [
                    'vms.catalog.service-categories.view',
                    'vms.catalog.services.view',
                    'vms.catalog.service-checklists.view',
                    'vms.catalog.service-areas.view',
                    'vms.catalog.sla-policies.view',
                    'vms.onboarding.vendors.view',
                    'vms.onboarding.vendor-contracts.view',
                    'crm.orders.work-orders.view',
                    // FieldOps execution rights
                    'fieldops.assignments.assigned-jobs.view',
                    'fieldops.assignments.assigned-jobs.start-visit',
                    'fieldops.execution.service-visits.view',
                    'fieldops.execution.service-visits.create',
                    'fieldops.execution.service-visits.update',
                    'fieldops.execution.service-visits.check-in',
                    'fieldops.completions.job-completions.view',
                    'fieldops.completions.job-completions.create',
                    'fieldops.completions.job-completions.update',
                    // Own payables visibility
                    'payable.invoices.vendor-invoices.view',
                    'payable.disbursements.vendor-payments.view',
                ],
            ],

            'customer' => [
                'description' => 'Customer portal user: raises and tracks work orders for scoped locations, views own contracts, invoices, and payments.',
                'permissions' => [
                    'crm.accounts.customers.view',
                    'crm.accounts.customer-locations.view',
                    'crm.agreements.customer-contracts.view',
                    'crm.orders.work-orders.view',
                    'crm.orders.work-orders.create',
                    'crm.orders.work-orders.update',
                    'crm.orders.work-orders.eligible-services',
                    'crm.orders.work-orders.cancel',
                    'vms.catalog.services.view',
                    'receivable.invoices.customer-invoices.view',
                    'receivable.collections.customer-payments.view',
                ],
            ],

            'field-ops-reviewer' => [
                'description' => 'Field operations QA supervisor: reviews service visits, verifies SLA compliance, approves completions, or requests rework.',
                'permissions' => [
                    'crm.orders.work-orders.view',
                    'crm.accounts.customer-locations.view',
                    'vms.catalog.service-checklists.view',
                    'vms.catalog.sla-policies.view',
                    'fieldops.assignments.assigned-jobs.view',
                    'fieldops.execution.service-visits.view',
                    'fieldops.completions.job-completions.view',
                    'fieldops.completions.job-completions.update',
                    'fieldops.completions.job-completions.approve-completion',
                    'fieldops.completions.job-completions.request-rework',
                ],
            ],

            'receivables-officer' => [
                'description' => 'Accounts receivable officer: generates, issues, and reconciles customer invoices and payment receipts.',
                'permissions' => array_values(array_unique(array_merge($receivablesAll, [
                    'crm.accounts.customers.view',
                    'crm.agreements.customer-contracts.view',
                    'crm.orders.work-orders.view',
                    'fieldops.completions.job-completions.view',
                ]))),
            ],

            'payables-officer' => [
                'description' => 'Accounts payable officer: generates monthly/quarterly vendor invoices, applies SLA deductions, approves payouts, and reconciles disbursements.',
                'permissions' => array_values(array_unique(array_merge($payablesAll, [
                    'vms.onboarding.vendors.view',
                    'vms.onboarding.vendor-contracts.view',
                    'crm.orders.work-orders.view',
                    'fieldops.completions.job-completions.view',
                ]))),
            ],
        ];
    }

    /**
     * @param  array<int, string>  $requested
     * @param  array<int, string>  $available
     * @return array<int, string>
     */
    protected function filterAvailablePermissions(array $requested, array $available): array
    {
        return array_values(array_intersect(array_unique($requested), $available));
    }
}
