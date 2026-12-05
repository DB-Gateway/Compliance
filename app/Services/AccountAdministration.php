<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountAdministration
{
    /** Call inside the same transaction as the profile account removal. */
    public function lockForChange(User $user, ?string $role, ?string $status, string $field = 'system_role', string $errorBag = 'default'): User
    {
        $administrators = $this->lockAdministrators();
        $user = $this->lockUser($user, $administrators);
        $this->ensureActiveAdministratorRemains($administrators, $user, $role, $status, $field, $errorBag);

        return $user;
    }

    /** Call inside the same transaction as the administrative account update. */
    public function lockForUpdate(User $actor, User $user, array $data = []): User
    {
        $administrators = $this->lockAdministrators();
        $currentActor = $administrators->find($actor->id);
        abort_unless($currentActor && $currentActor->signInBlockReason() === null && ! $currentActor->must_change_password, 403);

        $user = $this->lockUser($user, $administrators);
        $role = $data['system_role'] ?? $user->system_role;
        $status = $data['account_status'] ?? $user->account_status;
        $roleChanged = $role !== $user->system_role;
        $statusChanged = $status !== $user->account_status;

        $errors = [];
        foreach ([
            'expected_system_role' => $user->system_role,
            'expected_account_status' => $user->account_status,
        ] as $field => $current) {
            if (($roleChanged || $statusChanged || array_key_exists($field, $data)) && ($data[$field] ?? null) !== $current) {
                $errors[$field] = isset($data[$field])
                    ? 'This account changed after you opened it. Review its current access before saving.'
                    : 'Review and confirm this account’s current role and status before saving.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($actor->is($user) && $roleChanged) {
            throw ValidationException::withMessages(['system_role' => 'You cannot change your own role.']);
        }

        if ($actor->is($user) && $statusChanged) {
            throw ValidationException::withMessages(['account_status' => 'You cannot change your own account status.']);
        }

        if ($statusChanged && $user->account_status === User::STATUS_INACTIVE && $status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['account_status' => 'An inactive account must be reactivated before it can be suspended.']);
        }

        $this->ensureActiveAdministratorRemains(
            $administrators,
            $user,
            $role,
            $status,
            $roleChanged ? 'system_role' : 'account_status',
        );

        return $user;
    }

    public function revokeAccess(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        app(UserSessionRevoker::class)->revoke($user);
    }

    public function statusAction(string $status): string
    {
        return match ($status) {
            User::STATUS_SUSPENDED => 'account_suspended',
            User::STATUS_INACTIVE => 'account_deactivated',
            User::STATUS_ACTIVE => 'account_reactivated',
        };
    }

    /** @return Collection<int, User> */
    private function lockAdministrators(): Collection
    {
        // Keep the locking order consistent across administrator updates and profile removals.
        return User::where('system_role', User::ROLE_SYSTEM_ADMIN)->orderBy('id')->lockForUpdate()->get();
    }

    private function lockUser(User $user, Collection $administrators): User
    {
        return $administrators->find($user->id) ?? User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    private function ensureActiveAdministratorRemains(
        Collection $administrators,
        User $user,
        ?string $role,
        ?string $status,
        string $field,
        string $errorBag = 'default',
    ): void {

        if ($user->isSystemAdministrator() && $user->isActive()
            && ($role !== User::ROLE_SYSTEM_ADMIN || $status !== User::STATUS_ACTIVE)
            && ! $administrators->contains(fn (User $admin) => ! $admin->is($user) && $admin->signInBlockReason() === null)) {
            throw ValidationException::withMessages([
                $field => 'At least one active System Administrator who can sign in must remain.',
            ])->errorBag($errorBag);
        }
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
            'module' => AuditLog::MODULE_ADMINISTRATION,
            'description' => "{$request->user()->username}: {$action} ({$user->username}).",
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
