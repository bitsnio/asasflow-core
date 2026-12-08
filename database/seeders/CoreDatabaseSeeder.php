<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Illuminate\Database\Seeder;

class CoreDatabaseSeeder extends Seeder
{
    /**
     * Master database seeder for the Core module.
     */
    public function run(): void
    {
        $this->call([
            InitialCoreSeeder::class,
            CoreRolesSeeder::class,
            CoreSampleDataSeeder::class,
        ]);
    }
}
