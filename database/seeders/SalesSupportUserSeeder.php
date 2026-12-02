<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class SalesSupportUserSeeder extends Seeder
{
    public const USERNAME = 'sales-support';

    public function run(): void
    {
        if (User::where('username', self::USERNAME)->exists()) {
            return;
        }

        $password = config('auth.sales_support_bootstrap_password');
        if (! is_string($password) || blank($password)) {
            throw new RuntimeException('Set CMS_SALES_SUPPORT_BOOTSTRAP_PASSWORD before creating the Sales Support account.');
        }

        $demoAccount = app()->environment('local') && config('compliance.demo_accounts.enabled');

        User::firstOrCreate(
            ['username' => self::USERNAME],
            [
                'name' => 'Sales Support Officer',
                'password' => Hash::make($password),
                'system_role' => User::ROLE_SALES_SUPPORT,
                'department' => User::defaultDepartmentForRole(User::ROLE_SALES_SUPPORT),
                'account_status' => User::STATUS_ACTIVE,
                'must_change_password' => ! $demoAccount,
                'password_changed_at' => $demoAccount ? now() : null,
                'temporary_password_generated_at' => $demoAccount ? null : now(),
            ]
        );
    }
}
