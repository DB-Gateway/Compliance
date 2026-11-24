<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountUsernames
{
    public static function generate(string $name, string $role): string
    {
        $base = match ($role) {
            User::ROLE_SYSTEM_ADMIN => 'admin',
            User::ROLE_DND => 'dnd',
            default => Str::before(Str::lower(trim(Str::ascii($name))), ' '),
        };

        $base = substr((string) preg_replace('/[^a-z0-9]/', '', $base), 0, 30);

        if (strlen($base) < 3) {
            $base = 'user'.$base;
        }

        $username = $base;
        $suffix = 2;

        while (DB::table('users')->where('username', $username)->exists()) {
            $username = $base.$suffix++;
        }

        return $username;
    }
}
