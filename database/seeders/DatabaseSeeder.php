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
        ]);

        if (filled(config('auth.permits_licenses_bootstrap_password'))) {
            $this->call([
                PermitsLicensesUserSeeder::class,
            ]);
        }
    }
}
