<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Code-provisioned Permits & Licenses team bootstrap account.
 */
class PermitsLicensesUserSeeder extends Seeder
{
    public const USERNAME = 'permits';

    public const EMAIL = 'permits@gateway.ph';

    public function run(): void
    {
        if (User::where('username', self::USERNAME)->orWhere('email', self::EMAIL)->exists()) {
            return;
        }

        $password = config('auth.permits_licenses_bootstrap_password');
        if (! is_string($password) || blank($password)) {
            throw new RuntimeException('Set CMS_PERMITS_LICENSES_BOOTSTRAP_PASSWORD before creating the Permits & Licenses account.');
        }

        User::firstOrCreate(
            ['username' => self::USERNAME],
            [
                'name' => 'Permits & Licenses Officer',
                'email' => self::EMAIL,
                'password' => Hash::make($password),
                'system_role' => User::ROLE_PERMITS_LICENSES,
                'department' => 'Permits And Licenses',
                'area_id' => null,
                'branch_id' => null,
                'account_status' => User::STATUS_ACTIVE,
                'must_change_password' => false,
                'password_changed_at' => now(),
            ]
        );
    }
}
