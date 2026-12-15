<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Foundation\Database\Concerns\TargetsTenant;
use Illuminate\Database\Seeder;

class CoreDatabaseSeeder extends Seeder
{
    use TargetsTenant;

    /**
     * Master tenant-scoped database seeder for the Core module.
     *
     * Requires an explicit target tenant (`--tenant=<id|slug>` or `$tenant` argument).
     * Platform bootstrap (`CreateSuperAdminSeeder`) is intentionally separate and run once without `--tenant`.
     */
    public function run(int|string|null $tenant = null): void
    {
        $this->withTargetTenant($tenant, function (Tenant $resolvedTenant): void {
            $this->callWith(CoreRolesSeeder::class, ['tenant' => $resolvedTenant->id]);
            $this->callWith(CoreSampleDataSeeder::class, ['tenant' => $resolvedTenant->id]);
        });
    }
}
