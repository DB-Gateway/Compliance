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
            CompanyDocumentRosterSeeder::class,
            AdminUserSeeder::class,
        ]);

        if (filled(config('auth.permits_licenses_bootstrap_password'))) {
            $this->call([
                PermitsLicensesUserSeeder::class,
            ]);
        }

        if (filled(config('auth.bir_bootstrap_password'))) {
            $this->call([
                BirUserSeeder::class,
            ]);
        }

        if (filled(config('auth.sales_support_bootstrap_password'))) {
            $this->call(SalesSupportUserSeeder::class);
        }

        if (filled(config('auth.inventory_bootstrap_password'))) {
            $this->call(InventoryUserSeeder::class);
        }
    }
}
