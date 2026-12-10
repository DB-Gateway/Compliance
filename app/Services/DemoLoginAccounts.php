<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

class DemoLoginAccounts
{
    public function accounts(): array
    {
        if (! app()->environment('local') || ! config('compliance.demo_accounts.enabled')) {
            return [];
        }

        $credentials = array_filter([
            'dnd' => config('auth.dnd_bootstrap_password'),
            'permits' => config('auth.permits_licenses_bootstrap_password'),
            'bir' => config('auth.bir_bootstrap_password'),
            'sales-support' => config('auth.sales_support_bootstrap_password'),
            'inventory' => config('auth.inventory_bootstrap_password'),
            'admin' => config('auth.admin_bootstrap_password'),
        ], fn ($password) => is_string($password) && $password !== '');

        if ($credentials === []) {
            return [];
        }

        try {
            $users = User::whereIn('username', array_keys($credentials))
                ->where('account_status', User::STATUS_ACTIVE)
                ->get(['name', 'username', 'password', 'system_role', 'account_status', 'must_change_password', 'imported_default_password'])
                ->keyBy('username');
        } catch (QueryException $exception) {
            report($exception);

            return [];
        }

        $accounts = [];
        foreach ($credentials as $username => $password) {
            $user = $users->get($username);
            if ($user === null
                || $user->signInBlockReason() !== null
                || ($username === 'sales-support' && ! $user->isSalesSupport())
                || ($username === 'inventory' && ! $user->isInventory())
                || ! Hash::check($password, $user->password)
            ) {
                continue;
            }

            $accounts[] = [
                'username' => $username,
                'password' => $password,
                'name' => $user->name,
                'type' => $user->role_display_name,
            ];
        }

        return $accounts;
    }
}
