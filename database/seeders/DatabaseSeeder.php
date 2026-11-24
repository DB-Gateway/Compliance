<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AreaBranchMasterSeeder::class,
            DepartmentMasterSeeder::class,
            AdminUserSeeder::class,
            DndUserSeeder::class,
        ]);
    }
}
