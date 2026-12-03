<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DatabaseResetService;
use App\Services\ListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class AdministrationController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->hasFullAccess(),
            403,
            'Only the System Administrator can access this page.'
        );
    }

    public function roles(Request $request): View
    {
        $this->authorizeAdmin($request);

        $counts = User::query()
            ->selectRaw('system_role, COUNT(*) as total')
            ->groupBy('system_role')
            ->pluck('total', 'system_role');

        $configuredRoles = (array) config('compliance.roles', []);
        $roles = [];

        foreach ($configuredRoles as $key => $meta) {
            $roles[] = [
                'key' => $key,
                'name' => $meta['name'] ?? (User::ROLES[$key] ?? ucwords(str_replace('_', ' ', $key))),
                'scope' => $meta['scope'] ?? '',
                'permissions' => $meta['permissions'] ?? [],
            ];
        }

        return view('admin.roles.index', [
            'pageTitle' => 'Role Management',
            'roles' => $roles,
            'counts' => $counts,
        ]);
    }

    public function auditLogs(Request $request): View
    {
        $this->authorizeAdmin($request);

        $columns = Schema::getColumnListing('audit_logs');
        $hasUserId = in_array('user_id', $columns, true);
        $hasCreatedAt = in_array('created_at', $columns, true);
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';

        $query = DB::table('audit_logs');
        $month = $hasCreatedAt ? (ListFilters::from($request)['month'] ?? null) : null;
        ListFilters::applyMonth($query, $month, 'audit_logs.created_at');

        if ($hasUserId) {
            $query->leftJoin('users', 'audit_logs.user_id', '=', 'users.id')
                ->select('audit_logs.*', 'users.name as user_name', 'users.username as user_username');
        } else {
            $query->select('audit_logs.*');
        }

        if ($search !== '') {
            $query->where(function ($logQuery) use ($search, $columns, $hasUserId) {
                $hasCondition = false;

                foreach (['action', 'description', 'module'] as $column) {
                    if (in_array($column, $columns, true)) {
                        $method = $hasCondition ? 'orWhere' : 'where';
                        $logQuery->{$method}("audit_logs.{$column}", 'like', "%{$search}%");
                        $hasCondition = true;
                    }
                }

                if ($hasUserId) {
                    $method = $hasCondition ? 'orWhere' : 'where';

                    $logQuery->{$method}('users.name', 'like', "%{$search}%")
                        ->orWhere('users.username', 'like', "%{$search}%");
                }
            });
        }

        $logs = $query
            ->orderByDesc($hasCreatedAt ? 'audit_logs.created_at' : 'audit_logs.id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.audit-logs.index', [
            'pageTitle' => 'Audit Logs',
            'logs' => $logs,
            'month' => $month,
            'search' => $search,
            'hasCreatedAt' => $hasCreatedAt,
            'auditTimezone' => ListFilters::timezone(),
        ]);
    }

    public function settings(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.settings.index', [
            'pageTitle' => 'System Settings',
            'complianceConfig' => config('compliance'),
        ]);
    }

    public function verifyResetPassword(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $request->session()->forget('verified_reset');
        $password = $request->input('password');
        if (! is_string($password) || ! Hash::check($password, $request->user()->password)) {
            return to_route('admin.dashboard')->withErrors(['reset_password' => 'Enter your current administrator password.']);
        }

        $token = bin2hex(random_bytes(32));
        $request->session()->put('verified_reset', [
            'user' => $request->user()->id,
            'token' => $token,
            'expires' => now()->addMinutes(5)->timestamp,
        ]);

        return to_route('admin.dashboard')->with('reset_confirmation', $token);
    }

    public function resetDatabase(Request $request, DatabaseResetService $reset): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $currentUser = $request->user();
        $verified = $request->session()->pull('verified_reset');
        $confirmation = $request->input('confirmation');
        if (! $verified || $verified['user'] !== $currentUser->id || $verified['expires'] <= now()->timestamp
            || ! is_string($confirmation) || ! hash_equals($verified['token'], $confirmation)) {
            return to_route('admin.dashboard')->withErrors(['reset_password' => 'Verify your password before confirming the reset.']);
        }

        try {
            $pendingCleanup = $reset->reset($currentUser, $request->ip(), $request->userAgent());
        } catch (Throwable $exception) {
            Log::error('Database reset outcome could not be confirmed.', ['exception_type' => $exception::class]);

            return redirect()->route('admin.dashboard')->with('database_reset_error', 'The reset could not be confirmed. Check the audit trail and application log before retrying.');
        }

        $request->session()->regenerate();

        if ($pendingCleanup !== null) {
            return redirect()->route('admin.dashboard')->with('database_reset_warning', 'File cleanup is pending for reset '.$pendingCleanup.'. Use Reset Data again to retry the cleanup.');
        }

        return redirect()->route('admin.dashboard')->with('success', 'Operational records and uploads were cleared. Company folders, document-type folders, accounts, and audit history were preserved.');
    }
}
