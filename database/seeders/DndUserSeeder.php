<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Default DND (Dealers Network Development) account.
 */
class DndUserSeeder extends Seeder
{
    public const USERNAME = 'dnd';

    public const EMAIL = 'dnd@gateway.ph';

    public function run(): void
    {
        if (User::where('username', self::USERNAME)->orWhere('email', self::EMAIL)->exists()) {
            return;
        }

        $password = config('auth.dnd_bootstrap_password');
        if (! is_string($password) || blank($password)) {
            throw new RuntimeException('Set CMS_DND_BOOTSTRAP_PASSWORD before creating the initial DND account.');
        }

        $headOffice = Branch::where('code', 'KODAK-BLDG')->first()
            ?? Branch::where('is_active', true)->first();
        $ncrArea = Area::where('code', 'NCR')->first() ?? $headOffice?->area;

        User::firstOrCreate(
            ['username' => self::USERNAME],
            [
                'name' => 'DND Officer',
                'email' => self::EMAIL,
                'password' => Hash::make($password),
                'system_role' => User::ROLE_DND,
                'department' => 'Dealers Network Development',
                'area_id' => $ncrArea?->id,
                'branch_id' => $headOffice?->id,
                'account_status' => User::STATUS_ACTIVE,
                'must_change_password' => false,
                'password_changed_at' => now(),
            ]
        );
    }
}
