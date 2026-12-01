<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Code-provisioned BIR team bootstrap account.
 */
class BirUserSeeder extends Seeder
{
    public const USERNAME = 'bir';

    public const EMAIL = 'bir@gateway.ph';

    public function run(): void
    {
        if (User::where('username', self::USERNAME)->orWhere('email', self::EMAIL)->exists()) {
            return;
        }

        $password = config('auth.bir_bootstrap_password');
        if (! is_string($password) || blank($password)) {
            throw new RuntimeException('Set CMS_BIR_BOOTSTRAP_PASSWORD before creating the BIR team account.');
        }

        User::firstOrCreate(
            ['username' => self::USERNAME],
            [
                'name' => 'BIR Compliance Officer',
                'email' => self::EMAIL,
                'password' => Hash::make($password),
                'system_role' => User::ROLE_BIR,
                'department' => User::defaultDepartmentForRole(User::ROLE_BIR),
                'area_id' => null,
                'branch_id' => null,
                'account_status' => User::STATUS_ACTIVE,
                'must_change_password' => false,
                'password_changed_at' => now(),
            ]
        );
    }
}
