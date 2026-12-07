<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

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
            'permits' => config('auth.permits_licenses_bootstrap_password'),
            'bir' => config('auth.bir_bootstrap_password'),
            'sales-support' => config('auth.sales_support_bootstrap_password'),
            'inventory' => config('auth.inventory_bootstrap_password'),
        ], fn ($password) => is_string($password) && $password !== '');

        if ($credentials === []) {
            return [];
        }

        $groups = [];

        try {
            $users = User::whereIn('username', array_keys($credentials))
                ->where('account_status', User::STATUS_ACTIVE)
                ->with(['area:id,name', 'branch:id,name'])
                ->get(['id', 'name', 'username', 'password', 'system_role', 'area_id', 'branch_id', 'department', 'account_status', 'must_change_password', 'imported_default_password'])
                ->filter(fn (User $user) => $user->signInBlockReason() === null
                    && Hash::check($credentials[$user->username], $user->password))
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

            if ($permits = $users->get('permits')) {
                $groups['Permits & Licenses'][] = [
                    'username' => $permits->username,
                    'password' => $credentials['permits'],
                    'name' => $permits->name,
                    'type' => 'Permits & Licenses',
                    'scope' => 'Network-Wide Permits & Corporate Docs',
                    'accent' => '#6ee7b7',
                ];
            }

            if ($bir = $users->get('bir')) {
                $groups['BIR Compliance'][] = [
                    'username' => $bir->username,
                    'password' => $credentials['bir'],
                    'name' => $bir->name,
                    'type' => 'BIR Team',
                    'scope' => $bir->department ?: 'Financial Reporting & BIR Compliance',
                    'accent' => '#f9a8d4',
                ];
            }

            $salesSupport = $users->get('sales-support');
            if ($salesSupport?->isSalesSupport()) {
                $groups['Sales Support'][] = [
                    'username' => $salesSupport->username,
                    'password' => $credentials[$salesSupport->username],
                    'name' => $salesSupport->name,
                    'type' => $salesSupport->role_display_name,
                    'scope' => 'LTO Applications & Renewals',
                    'accent' => '#c4b5fd',
                ];
            }

            $inventory = $users->get('inventory');
            if ($inventory?->isInventory()) {
                $groups['Inventory'][] = [
                    'username' => $inventory->username,
                    'password' => $credentials[$inventory->username],
                    'name' => $inventory->name,
                    'type' => $inventory->role_display_name,
                    'scope' => 'Shared Renewal Unsold-Unit Queue',
                    'accent' => '#67e8f9',
                ];
            }
        } catch (QueryException $exception) {
            report($exception);
        }

        return $groups;
    }
}
