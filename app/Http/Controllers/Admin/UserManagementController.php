<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSystemUserRequest;
use App\Http\Requests\UpdateSystemUserRequest;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Department;
use App\Models\User;
use App\Services\AccountAdministration;
use App\Services\ListFilters;
use App\Services\UserSessionRevoker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserManagementController extends Controller
{
    private const IMPORT_DEFAULT_PASSWORD = 'Gateway@2026';

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasFullAccess(), 403, 'Unauthorized access.');
    }

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        $search = trim((string) $request->query('search'));
        $month = ListFilters::from($request)['month'] ?? null;

        $userQuery = User::with(['area', 'branch', 'assignedBranches']);
        ListFilters::applyMonth($userQuery, $month);

        $users = $userQuery
            ->when($search !== '', fn ($query) => $query->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('system_role', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
            ))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $branches = Branch::with('area')->orderBy('name')->get();

        return view('admin.users.index', [
            'pageTitle' => 'User Management',
            'users' => $users,
            'month' => $month,
            'areas' => Area::orderBy('name')->get(),
            'branches' => $branches,
            'branchHeads' => $this->getBranchHeads($branches),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(),
            'roles' => User::ROLES,
            'counts' => [
                'active' => User::where('account_status', User::STATUS_ACTIVE)->count(),
                'system_admins' => User::where('system_role', User::ROLE_SYSTEM_ADMIN)->count(),
                'dnd' => User::where('system_role', User::ROLE_DND)->count(),
                'password_change_required' => User::where('must_change_password', true)->count(),
            ],
        ]);
    }

    private function getBranchHeads($branches)
    {
        return $branches
            ->whereNotNull('branch_head_name')
            ->filter(fn ($b) => trim((string) $b->branch_head_name) !== '')
            ->groupBy('branch_head_name')
            ->map(function ($group, $headName) {
                return [
                    'name' => $headName,
                    'role' => $group->first()->branch_head_role ?? 'GM',
                    'mobile' => $group->first()->branch_head_mobile ?? '',
                    'area_id' => $group->first()->area_id,
                    'area_name' => $group->first()->area?->name ?? '',
                    'branch_ids' => $group->pluck('id')->values()->all(),
                    'branch_count' => $group->count(),
                    'branches' => $group->map(fn ($b) => [
                        'id' => $b->id,
                        'name' => $b->name,
                        'code' => $b->code,
                    ])->values()->all(),
                ];
            })
            ->sortBy('name')
            ->values();
    }

    public function downloadImportTemplate(Request $request): StreamedResponse
    {
        $this->authorizeAdmin($request);

        return response()->streamDownload(function () {
            $file = fopen('php://output', 'w');

            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'full_name',
                'username',
                'user_role',
                'department',
                'area_code',
                'primary_branch_code',
                'status',
            ]);

            fputcsv($file, [
                'DND Compliance Officer',
                'dnd.officer',
                User::ROLE_DND,
                'Dealers Network Development',
                'NCR',
                '',
                'active',
            ]);

            fputcsv($file, [
                'System Admin Backup',
                'admin.backup',
                User::ROLE_SYSTEM_ADMIN,
                'Information Technology Department',
                '',
                '',
                'active',
            ]);

            fclose($file);
        }, 'Gateway_CMS_User_Import_Template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $request->validate([
            'import_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $handle = fopen($request->file('import_file')->getRealPath(), 'r');

        if (! $handle) {
            return back()->withErrors([
                'import_file' => 'Unable to read the selected file.',
            ]);
        }

        $header = fgetcsv($handle);

        if (! is_array($header)) {
            fclose($handle);

            return back()->withErrors([
                'import_file' => 'The import file is empty or invalid.',
            ]);
        }

        $header = array_map(
            fn ($value) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $value))),
            $header
        );

        $requiredHeaders = [
            'full_name',
            'username',
            'user_role',
            'department',
            'area_code',
            'primary_branch_code',
            'status',
        ];

        foreach ($requiredHeaders as $requiredHeader) {
            if (! in_array($requiredHeader, $header, true)) {
                fclose($handle);

                return back()->withErrors([
                    'import_file' => "Missing required column: {$requiredHeader}. Please use the downloaded template.",
                ]);
            }
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];
        $rowNumber = 1;
        $allowedRoles = array_keys(User::ROLES);

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            if (count(array_filter($row, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            if (count($row) > count($header)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Too many columns. Please use the downloaded template.";

                continue;
            }

            $data = array_combine($header, array_pad($row, count($header), ''));

            $name = trim((string) ($data['full_name'] ?? ''));
            $username = strtolower(trim((string) ($data['username'] ?? '')));
            $role = trim((string) ($data['user_role'] ?? ''));
            $department = trim((string) ($data['department'] ?? ''))
                ?: ($role === User::ROLE_DND ? 'Dealers Network Development' : 'Information Technology Department');
            $areaCode = strtoupper(trim((string) ($data['area_code'] ?? '')));
            $branchCode = strtoupper(trim((string) ($data['primary_branch_code'] ?? '')));
            $status = strtolower(trim((string) ($data['status'] ?? 'active'))) ?: 'active';

            if ($name === '' || ! preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/D', $username)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Full name and a valid username are required.";

                continue;
            }

            if (! in_array($role, $allowedRoles, true)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Invalid user role ({$role}). Allowed roles: ".implode(', ', $allowedRoles).'.';

                continue;
            }

            if (! in_array($status, [User::STATUS_ACTIVE, User::STATUS_INACTIVE], true)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Status must be active or inactive.";

                continue;
            }

            if (User::where('username', $username)->exists()) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: {$username} already exists.";

                continue;
            }

            $area = $areaCode !== ''
                ? Area::whereRaw('UPPER(code) = ?', [$areaCode])->first()
                : null;

            if ($areaCode !== '' && $area === null) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Unknown area code ({$areaCode}).";

                continue;
            }

            $branch = $branchCode !== ''
                ? Branch::whereRaw('UPPER(code) = ?', [$branchCode])->first()
                : null;

            if ($branchCode !== '' && $branch === null) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Unknown primary branch code ({$branchCode}).";

                continue;
            }

            if ($area && $branch && (int) $branch->area_id !== (int) $area->id) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Primary branch {$branchCode} does not belong to area {$areaCode}.";

                continue;
            }

            try {
                DB::transaction(function () use (
                    $name,
                    $username,
                    $role,
                    $department,
                    $status,
                    $area,
                    $branch,
                    $request
                ) {
                    $isAllAccess = $role === User::ROLE_SYSTEM_ADMIN;

                    $user = User::create([
                        'name' => $name,
                        'username' => $username,
                        'password' => Hash::make(self::IMPORT_DEFAULT_PASSWORD),
                        'area_id' => $isAllAccess ? null : ($branch?->area_id ?? $area?->id),
                        'branch_id' => $isAllAccess ? null : $branch?->id,
                        'system_role' => $role,
                        'department' => $department,
                        'account_status' => $status,
                        'must_change_password' => true,
                        'password_changed_at' => null,
                        'temporary_password_generated_at' => now(),
                        'imported_default_password' => true,
                    ]);
                    $accounts = app(AccountAdministration::class);
                    $accounts->audit($request, $user, 'user_imported', null, $accounts->snapshot($user));
                });

                $imported++;
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: Unable to create user.";
            }
        }

        fclose($handle);

        return redirect()
            ->route('admin.users.index')
            ->with('import_result', [
                'imported' => $imported,
                'skipped' => $skipped,
                'errors' => array_slice($errors, 0, 15),
            ]);
    }

    public function exportCredentials(Request $request): StreamedResponse
    {
        $this->authorizeAdmin($request);

        return response()->streamDownload(function () {
            $file = fopen('php://output', 'w');

            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'Full Name',
                'Username',
                'User Role',
                'Department',
                'Area Code',
                'Primary Branch Code',
                'Account Status',
                'Password Status',
                'Temporary Password',
            ]);

            User::with(['area', 'branch'])
                ->orderBy('name')
                ->chunk(200, function ($users) use ($file) {
                    foreach ($users as $user) {
                        $passwordStatus = $user->must_change_password
                            ? 'Change required'
                            : 'Password already changed';

                        $temporaryPassword = $user->must_change_password
                            && $user->imported_default_password
                            ? self::IMPORT_DEFAULT_PASSWORD
                            : '';

                        fputcsv($file, [
                            $user->name,
                            $user->username,
                            $user->system_role,
                            $user->department,
                            $user->area?->code ?? 'ALL-AREAS',
                            $user->branch?->code ?? 'ALL-BRANCHES',
                            $user->account_status,
                            $passwordStatus,
                            $temporaryPassword,
                        ]);
                    }
                });

            fclose($file);
        }, 'Gateway_CMS_User_Credentials_'.now()->format('Y-m-d_His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function show(Request $request, User $user): View
    {
        $this->authorizeAdmin($request);

        return view('admin.users.show', [
            'pageTitle' => 'User Details',
            'managedUser' => $user->load(['area', 'branch', 'assignedBranches']),
        ]);
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorizeAdmin($request);

        $branches = Branch::with('area')->orderBy('name')->get();

        return view('admin.users.edit', [
            'pageTitle' => 'Edit User',
            'managedUser' => $user->load('assignedBranches'),
            'areas' => Area::orderBy('name')->get(),
            'branches' => $branches,
            'branchHeads' => $this->getBranchHeads($branches),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(),
            'roles' => User::ROLES,
        ]);
    }

    public function store(StoreSystemUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $isAllAccess = $data['system_role'] === User::ROLE_SYSTEM_ADMIN;

        $primaryBranch = ! $isAllAccess && isset($data['branch_id'])
            ? Branch::find($data['branch_id'])
            : null;
        $temporaryPassword = Str::password(12);

        $defaultDepartment = $data['system_role'] === User::ROLE_DND
            ? 'Dealers Network Development'
            : 'Information Technology Department';

        $user = DB::transaction(function () use ($request, $data, $isAllAccess, $primaryBranch, $temporaryPassword, $defaultDepartment) {
            $user = User::create([
                'name' => $data['name'],
                'username' => strtolower($data['username']),
                'password' => Hash::make($temporaryPassword),
                'area_id' => $isAllAccess ? null : ($primaryBranch?->area_id ?? $data['area_id'] ?? null),
                'branch_id' => $isAllAccess ? null : ($data['branch_id'] ?? null),
                'system_role' => $data['system_role'],
                'department' => filled($data['department'] ?? null) ? $data['department'] : $defaultDepartment,
                'account_status' => User::STATUS_ACTIVE,
                'must_change_password' => true,
                'temporary_password_generated_at' => now(),
                'imported_default_password' => false,
            ]);

            $user->assignedBranches()->sync($isAllAccess ? [] : ($data['assigned_branch_ids'] ?? []));

            $accounts = app(AccountAdministration::class);
            $accounts->audit($request, $user, 'user_created', null, $accounts->snapshot($user));

            return $user;
        });

        return redirect()->route('admin.users.index')->with('temporary_credentials', [
            'name' => $user->name,
            'username' => $user->username,
            'password' => $temporaryPassword,
        ]);
    }

    public function update(UpdateSystemUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $isAllAccess = $data['system_role'] === User::ROLE_SYSTEM_ADMIN;

        $primaryBranch = ! $isAllAccess && isset($data['branch_id'])
            ? Branch::find($data['branch_id'])
            : null;

        $defaultDepartment = $data['system_role'] === User::ROLE_DND
            ? 'Dealers Network Development'
            : 'Information Technology Department';

        DB::transaction(function () use ($request, $user, $data, $isAllAccess, $primaryBranch, $defaultDepartment) {
            $accounts = app(AccountAdministration::class);
            $user = $accounts->lockForChange($user, $data['system_role'], $data['account_status']);
            $oldValues = $accounts->snapshot($user);
            $user->update([
                'name' => $data['name'],
                'username' => strtolower($data['username']),
                'area_id' => $isAllAccess ? null : ($primaryBranch?->area_id ?? $data['area_id'] ?? null),
                'branch_id' => $isAllAccess ? null : ($data['branch_id'] ?? null),
                'system_role' => $data['system_role'],
                'department' => filled($data['department'] ?? null) ? $data['department'] : $defaultDepartment,
                'account_status' => $data['account_status'],
            ]);

            $user->assignedBranches()->sync($isAllAccess ? [] : ($data['assigned_branch_ids'] ?? []));
            $accounts->audit($request, $user, 'user_updated', $oldValues, $accounts->snapshot($user));
        });

        return redirect()->route('admin.users.index')->with('success', 'User updated successfully.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $temporaryPassword = Str::password(12);

        DB::transaction(function () use ($request, $user, $temporaryPassword) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $accounts = app(AccountAdministration::class);
            $oldValues = $accounts->snapshot($user);
            $user->forceFill([
                'password' => Hash::make($temporaryPassword),
                'remember_token' => Str::random(60),
                'must_change_password' => true,
                'password_changed_at' => null,
                'temporary_password_generated_at' => now(),
                'imported_default_password' => false,
            ])->save();

            app(UserSessionRevoker::class)->revoke($user);
            $accounts->audit($request, $user, 'user_password_reset', $oldValues, $accounts->snapshot($user));
        });

        return redirect()->route('admin.users.index')->with('temporary_credentials', [
            'name' => $user->name,
            'username' => $user->username,
            'password' => $temporaryPassword,
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdmin($request);

        if ($request->user()->is($user)) {
            return back()->withErrors([
                'delete_user' => 'You cannot delete your own account.',
            ]);
        }

        DB::transaction(function () use ($request, $user) {
            $accounts = app(AccountAdministration::class);
            $user = $accounts->lockForChange($user, null, null, 'delete_user');
            $accounts->audit($request, $user, 'user_deleted', $accounts->snapshot($user), null);
            $user->assignedBranches()->detach();
            $user->delete();
        });

        return redirect()->route('admin.users.index')->with('success', 'User deleted successfully.');
    }
}
