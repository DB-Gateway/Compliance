<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AccountAdministration
{
    /** Call inside the same transaction as the account update or deletion. */
    public function lockForChange(User $user, ?string $role, ?string $status, string $field = 'system_role', string $errorBag = 'default'): User
    {
        // Lock administrators in a consistent order before locking the target account.
        $administrators = User::where('system_role', User::ROLE_SYSTEM_ADMIN)
            ->orderBy('id')->lockForUpdate()->get();
        $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

        if ($user->isSystemAdministrator() && $user->isActive()
            && ($role !== User::ROLE_SYSTEM_ADMIN || $status !== User::STATUS_ACTIVE)
            && ! $administrators->contains(fn (User $admin) => ! $admin->is($user) && $admin->isActive())) {
            throw ValidationException::withMessages([
                $field => 'At least one active System Administrator must remain. Activate another administrator before changing or deleting this account.',
            ])->errorBag($errorBag);
        }

        return $user;
    }

    public function snapshot(User $user): array
    {
        return $user->only([
            'name', 'username', 'system_role', 'account_status', 'department', 'area_id', 'branch_id',
            'must_change_password', 'password_changed_at', 'temporary_password_generated_at', 'imported_default_password',
        ]) + ['assigned_branch_ids' => $user->assignedBranches()->orderBy('branches.id')->pluck('branches.id')->all()];
    }

    public function audit(Request $request, User $user, string $action, ?array $oldValues, ?array $newValues): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'action' => $action,
            'module' => 'Administration',
            'description' => "{$request->user()->username}: {$action} ({$user->username}).",
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
