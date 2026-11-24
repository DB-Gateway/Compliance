<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;

class DemoLoginAccounts
{
    public function groups(): array
    {
        if (! app()->environment('local') || ! config('compliance.demo_accounts.enabled')) {
            return [];
        }

        $credentials = array_filter([
            'admin' => config('auth.admin_bootstrap_password'),
            'dnd' => config('auth.dnd_bootstrap_password'),
        ], fn ($password) => is_string($password) && $password !== '');

        if ($credentials === []) {
            return [];
        }

        $groups = [];

        try {
            $users = User::whereIn('username', array_keys($credentials))
                ->where('account_status', User::STATUS_ACTIVE)
                ->with(['area:id,name', 'branch:id,name'])
                ->get(['id', 'name', 'username', 'system_role', 'area_id', 'branch_id', 'department'])
                ->keyBy('username');

            if ($admin = $users->get('admin')) {
                $groups['System Administration'][] = [
                    'username' => $admin->username,
                    'password' => $credentials['admin'],
                    'name' => $admin->name,
                    'type' => 'System Administrator',
                    'scope' => 'Full Access — All Areas',
                    'accent' => '#fcd34d',
                ];
            }

            if ($dnd = $users->get('dnd')) {
                $groups['Dealers Network Development'][] = [
                    'username' => $dnd->username,
                    'password' => $credentials['dnd'],
                    'name' => $dnd->name,
                    'type' => 'DND (Dealers Network Development)',
                    'scope' => $dnd->department ?: 'Dealers Network Development',
                    'accent' => '#93c5fd',
                ];
            }
        } catch (QueryException $exception) {
            report($exception);
        }

        return $groups;
    }
}
