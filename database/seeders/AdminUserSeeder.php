<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Default System Administrator account. Password must be changed on first login.
 */
class AdminUserSeeder extends Seeder
{
    public const USERNAME = 'admin';

    public const EMAIL = 'admin@gateway.ph';

    public function run(): void
    {
        if (User::where('system_role', User::ROLE_SYSTEM_ADMIN)
            ->orWhere('username', self::USERNAME)->orWhere('email', self::EMAIL)->exists()) {
            return;
        }

        $password = config('auth.admin_bootstrap_password');
        if (! is_string($password) || blank($password)) {
            throw new RuntimeException('Set CMS_ADMIN_BOOTSTRAP_PASSWORD before creating the initial administrator.');
        }

        $headOffice = Branch::where('code', 'KODAK-BLDG')->first()
            ?? Branch::where('is_active', true)->first();
        $ncrArea = Area::where('code', 'NCR')->first() ?? $headOffice?->area;

        User::firstOrCreate(
            ['username' => self::USERNAME],
            [
                'name' => 'System Administrator',
                'email' => self::EMAIL,
                'password' => Hash::make($password),
                'system_role' => User::ROLE_SYSTEM_ADMIN,
                'department' => 'Information Technology Department',
                'area_id' => $ncrArea?->id,
                'branch_id' => $headOffice?->id,
                'account_status' => User::STATUS_ACTIVE,
                'must_change_password' => true,
                'temporary_password_generated_at' => now(),
            ]
        );
    }
}
