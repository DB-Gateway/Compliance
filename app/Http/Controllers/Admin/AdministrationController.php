<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DatabaseResetService;
use App\Services\ListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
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

        foreach (User::ROLES as $key => $name) {
            $meta = $configuredRoles[$key] ?? [];
            $workspaces = $meta['workspaces'] ?? [];
            $permissions = $meta['permissions'] ?? [];

            foreach ($meta['features'] ?? [] as $feature => $access) {
                if (config("compliance.features.{$feature}", false)) {
                    array_push($workspaces, ...($access['workspaces'] ?? []));
                    array_push($permissions, ...($access['permissions'] ?? []));
                }
            }

            $roles[] = [
                'key' => $key,
                'name' => $name,
                'workspaces' => $workspaces,
                'permissions' => $permissions,
                'user_count' => (int) ($counts[$key] ?? 0),
            ];
        }

        return view('admin.roles.index', [
            'roles' => $roles,
        ]);
    }

    public function auditLogs(Request $request): View
    {
        $this->authorizeAdmin($request);

        $timezone = ListFilters::timezone();
        $hasCreatedAt = Schema::hasColumn('audit_logs', 'created_at');
        $filters = $this->parseAuditLogFilters($request, $hasCreatedAt);

        $query = $this->buildAuditLogQuery($filters, $hasCreatedAt);

        $logs = $query
            ->orderByDesc($hasCreatedAt ? 'audit_logs.created_at' : 'audit_logs.id')
            ->orderByDesc('audit_logs.id')
            ->paginate(20)
            ->withQueryString();

        $todayStartUtc = Carbon::now($timezone)->startOfDay()->utc();
        $securityModules = array_merge(
            AuditLog::rawModulesForCanonical(AuditLog::MODULE_AUTHENTICATION),
            AuditLog::rawModulesForCanonical(AuditLog::MODULE_ADMINISTRATION),
            AuditLog::rawModulesForCanonical(AuditLog::MODULE_SYSTEM),
        );
        $complianceModules = array_merge(
            AuditLog::rawModulesForCanonical(AuditLog::MODULE_DEALER_DEVELOPMENT),
            AuditLog::rawModulesForCanonical(AuditLog::MODULE_PERMITS_LICENSES),
            AuditLog::rawModulesForCanonical(AuditLog::MODULE_SALES_SUPPORT),
        );

        $summary = [
            'total' => AuditLog::query()->count(),
            'today' => $hasCreatedAt
                ? AuditLog::query()->where('created_at', '>=', $todayStartUtc)->count()
                : 0,
            'security' => AuditLog::query()->whereIn('module', $securityModules)->count(),
            'compliance' => AuditLog::query()->whereIn('module', $complianceModules)->count(),
            'critical' => AuditLog::query()->whereIn('action', AuditLog::CRITICAL_ACTIONS)->count(),
        ];

        $actorOptions = ['system' => 'System / Deleted Account']
            + User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'username'])
                ->mapWithKeys(fn (User $u) => [(string) $u->id => "{$u->name} (@{$u->username})"])
                ->all();

        $eventPayloads = [];
        foreach ($logs as $log) {
            $eventPayloads[(string) $log->id] = $this->presentAuditEvent($log, $timezone);
        }

        $focusedEvent = $filters['event'] !== null
            ? ($eventPayloads[(string) $filters['event']] ?? null)
            : null;

        return view('admin.audit-logs.index', [
            'pageTitle' => 'Audit Logs',
            'logs' => $logs,
            'summary' => $summary,
            'filters' => $filters,
            'search' => $filters['search'],
            'month' => $filters['month'],
            'moduleOptions' => AuditLog::MODULES,
            'categoryOptions' => AuditLog::CATEGORIES,
            'actorOptions' => $actorOptions,
            'hasCreatedAt' => $hasCreatedAt,
            'cleanupMonths' => AuditLogCleanupController::MONTHS,
            'auditTimezone' => $timezone,
            'eventPayloads' => $eventPayloads,
            'focusedEvent' => $focusedEvent,
            'exportQuery' => array_filter([
                'search' => $filters['search'],
                'module' => $filters['module'],
                'category' => $filters['category'],
                'actor' => $filters['actor'],
                'month' => $filters['month'],
                'event' => $filters['event'],
            ], fn ($v) => $v !== null && $v !== ''),
        ]);
    }

    public function exportAuditLogs(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        $this->authorizeAdmin($request);

        $timezone = ListFilters::timezone();
        $hasCreatedAt = Schema::hasColumn('audit_logs', 'created_at');
        $filters = $this->parseAuditLogFilters($request, $hasCreatedAt);

        $rows = $this->buildAuditLogQuery($filters, $hasCreatedAt)
            ->orderByDesc($hasCreatedAt ? 'audit_logs.created_at' : 'audit_logs.id')
            ->orderByDesc('audit_logs.id')
            ->limit(5000)
            ->get();

        $activeFilters = array_filter([
            'search' => $filters['search'],
            'module' => $filters['module'],
            'category' => $filters['category'],
            'actor' => $filters['actor'],
            'month' => $filters['month'],
            'event' => $filters['event'],
        ], fn ($value) => $value !== null && $value !== '');

        $auditLogger->record(
            action: 'audit_logs_exported',
            module: AuditLog::MODULE_ADMINISTRATION,
            description: sprintf('Exported %d audit log %s to CSV.', $rows->count(), $rows->count() === 1 ? 'entry' : 'entries'),
            newValues: [
                'exported_count' => $rows->count(),
                'filters' => $activeFilters === [] ? 'all' : $activeFilters,
            ],
            request: $request,
        );

        $filename = 'Gateway_CMS_Audit_Logs_'.Carbon::now($timezone)->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($rows, $timezone): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Event Reference',
                "Date & Time ({$timezone})",
                'Actor Name',
                'Actor Username',
                'Actor Role',
                'Module',
                'Action',
                'Target',
                'Description',
                'IP Address',
                'Client',
                'Changes',
            ], escape: '');

            foreach ($rows as $log) {
                $presented = $this->presentAuditEvent($log, $timezone);
                $changeSummary = collect($presented['changes'])
                    ->map(fn (array $change) => "{$change['label']}: {$change['before']} -> {$change['after']}")
                    ->implode('; ');

                fputcsv($handle, array_map([$this, 'csvSafeCell'], [
                    $presented['reference'],
                    $presented['timestamp_display'],
                    $presented['actor_name'],
                    $presented['actor_username'] ?: '—',
                    $presented['actor_role'] ?: '—',
                    $presented['module'],
                    $presented['action_label'],
                    $presented['subject_label'] ?: '—',
                    $presented['description'],
                    $presented['ip_address'] ?: '—',
                    $presented['user_agent_summary'] ?: '—',
                    $changeSummary !== '' ? $changeSummary : '—',
                ]), escape: '');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{search: string, module: string, category: string, actor: string, month: ?string, event: ?int}
     */
    private function parseAuditLogFilters(Request $request, bool $hasCreatedAt): array
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';

        $module = $request->query('module');
        $module = is_string($module) ? AuditLog::canonicalModule($module) : '';
        if (! array_key_exists($module, AuditLog::MODULES)) {
            $module = '';
        }

        $category = $request->query('category');
        $category = is_string($category) && array_key_exists($category, AuditLog::CATEGORIES) ? $category : '';

        $rawActor = $request->query('actor');
        $actor = '';
        if ($rawActor === 'system') {
            $actor = 'system';
        } elseif (is_scalar($rawActor)) {
            $actorId = filter_var($rawActor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($actorId !== false) {
                $actor = (string) $actorId;
            }
        }

        $month = $hasCreatedAt ? (ListFilters::from($request)['month'] ?? null) : null;

        $event = null;
        if ($request->has('event')) {
            $parsedEvent = filter_var($request->query('event'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $event = $parsedEvent !== false ? (int) $parsedEvent : 0;
        }

        return [
            'search' => $search,
            'module' => $module,
            'category' => $category,
            'actor' => $actor,
            'month' => $month,
            'event' => $event,
        ];
    }

    /**
     * @param  array{search: string, module: string, category: string, actor: string, month: ?string, event: ?int}  $filters
     */
    private function buildAuditLogQuery(array $filters, bool $hasCreatedAt): Builder
    {
        $columns = Schema::getColumnListing('audit_logs');
        $hasUserId = in_array('user_id', $columns, true);

        $query = AuditLog::query();

        if ($hasUserId) {
            $query->leftJoin('users', 'audit_logs.user_id', '=', 'users.id')
                ->select(
                    'audit_logs.*',
                    'users.name as actor_name',
                    'users.username as actor_username',
                    'users.system_role as actor_role'
                );
        } else {
            $query->select('audit_logs.*');
        }

        if ($filters['event'] !== null) {
            $query->where('audit_logs.id', $filters['event']);
        }

        if ($hasCreatedAt) {
            ListFilters::applyMonth($query, $filters['month'], 'audit_logs.created_at');
        }

        if ($filters['module'] !== '') {
            $query->whereIn('audit_logs.module', AuditLog::rawModulesForCanonical($filters['module']));
        }

        if ($filters['category'] !== '') {
            $this->applyAuditCategoryFilter($query, $filters['category']);
        }

        if ($hasUserId && $filters['actor'] !== '') {
            if ($filters['actor'] === 'system') {
                $query->whereNull('audit_logs.user_id');
            } else {
                $query->where('audit_logs.user_id', (int) $filters['actor']);
            }
        }

        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function (Builder $logQuery) use ($search, $columns, $hasUserId): void {
                $hasCondition = false;

                foreach (['action', 'description', 'module', 'subject_type', 'ip_address'] as $column) {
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

                if (preg_match('/^aud-?(\d+)$/i', $search, $matches)) {
                    $logQuery->orWhere('audit_logs.id', (int) $matches[1]);
                }
            });
        }

        return $query;
    }

    private function applyAuditCategoryFilter(Builder $query, string $category): void
    {
        if ($category === 'security') {
            $query->whereIn('audit_logs.module', array_merge(
                AuditLog::rawModulesForCanonical(AuditLog::MODULE_AUTHENTICATION),
                AuditLog::rawModulesForCanonical(AuditLog::MODULE_ADMINISTRATION),
                AuditLog::rawModulesForCanonical(AuditLog::MODULE_SYSTEM),
            ));

            return;
        }

        if ($category === 'compliance') {
            $query->whereIn('audit_logs.module', array_merge(
                AuditLog::rawModulesForCanonical(AuditLog::MODULE_DEALER_DEVELOPMENT),
                AuditLog::rawModulesForCanonical(AuditLog::MODULE_PERMITS_LICENSES),
                AuditLog::rawModulesForCanonical(AuditLog::MODULE_SALES_SUPPORT),
            ));

            return;
        }

        if ($category === 'master_data') {
            $query->where(function (Builder $sub): void {
                $sub->whereIn('audit_logs.module', AuditLog::rawModulesForCanonical(AuditLog::MODULE_AREAS_BRANCHES))
                    ->orWhereIn('audit_logs.action', ['company_created', 'company_updated', 'company_deactivated']);
            });

            return;
        }

        if ($category === 'critical') {
            $query->whereIn('audit_logs.action', AuditLog::CRITICAL_ACTIONS);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentAuditEvent(AuditLog $log, string $timezone): array
    {
        $rawCreatedAt = $log->getRawOriginal('created_at');
        $timestamp = $rawCreatedAt
            ? Carbon::parse($rawCreatedAt, 'UTC')->setTimezone($timezone)
            : null;

        $actorRoleKey = $log->getAttribute('actor_role');
        $actorRole = is_string($actorRoleKey) && isset(User::ROLES[$actorRoleKey])
            ? User::ROLES[$actorRoleKey]
            : null;

        $canonicalModule = AuditLog::canonicalModule($log->module);

        return [
            'id' => $log->id,
            'reference' => sprintf('AUD-%06d', $log->id),
            'timestamp_display' => $timestamp ? $timestamp->format('M d, Y h:i A') : '—',
            'timestamp_iso' => $timestamp?->toIso8601String(),
            'timezone' => $timezone,
            'module' => $canonicalModule,
            'action' => $log->action ?: 'system_activity',
            'action_label' => AuditLog::actionLabel($log->action),
            'badge_variant' => AuditLog::actionBadgeVariant($log->action),
            'description' => $log->description ?: $canonicalModule,
            'actor_name' => $log->getAttribute('actor_name') ?: 'System / Unknown User',
            'actor_username' => $log->getAttribute('actor_username'),
            'actor_role' => $actorRole,
            'subject_label' => AuditLog::subjectLabel($log->subject_type, $log->subject_id),
            'ip_address' => $log->ip_address,
            'user_agent_summary' => AuditLog::summarizeUserAgent($log->user_agent),
            'user_agent_raw' => $log->user_agent,
            'changes' => AuditLog::changeDiff($log->old_values, $log->new_values),
        ];
    }

    private function csvSafeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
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
        $options = array_keys(DatabaseResetService::OPTIONS);
        $validator = Validator::make($request->only('categories'), [
            'categories' => ['required', 'array', 'list', 'max:'.count($options)],
            'categories.*' => ['bail', 'required', 'string', 'distinct', Rule::in($options)],
        ], [
            'categories.required' => 'Select at least one type of data to reset.',
            'categories.*' => 'Choose from the listed reset options.',
        ]);
        $selection = array_values(array_intersect($options, array_filter((array) $request->input('categories'), 'is_string')));
        if ($validator->fails()) {
            return to_route('admin.dashboard')->withErrors($validator)->withInput(['categories' => $selection]);
        }

        $password = $request->input('password');
        if (! is_string($password) || ! Hash::check($password, $request->user()->password)) {
            return to_route('admin.dashboard')->withErrors(['reset_password' => 'Enter your current administrator password.'])
                ->withInput(['categories' => $selection]);
        }

        $token = bin2hex(random_bytes(32));
        $request->session()->put('verified_reset', [
            'user' => $request->user()->id,
            'token' => $token,
            'expires' => now()->addMinutes(5)->timestamp,
            'categories' => $selection,
        ]);

        return to_route('admin.dashboard')->with('reset_confirmation', $token);
    }

    public function resetDatabase(Request $request, DatabaseResetService $reset): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $currentUser = $request->user();
        $verified = $request->session()->pull('verified_reset');
        $confirmation = $request->input('confirmation');
        if (empty($verified['categories']) || $verified['user'] !== $currentUser->id || $verified['expires'] <= now()->timestamp
            || array_diff($verified['categories'], array_keys(DatabaseResetService::OPTIONS))
            || ! is_string($confirmation) || ! hash_equals($verified['token'], $confirmation)) {
            return to_route('admin.dashboard')->withErrors(['reset_password' => 'Verify your password again to review the reset.'])
                ->withInput(['categories' => array_values(array_intersect(array_keys(DatabaseResetService::OPTIONS), $verified['categories'] ?? []))]);
        }

        try {
            $result = $reset->reset($currentUser, $verified['categories'], $request->ip(), $request->userAgent());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return to_route('admin.dashboard')->withErrors($exception->errors())
                ->withInput(['categories' => $verified['categories']]);
        } catch (Throwable $exception) {
            Log::error('Database reset outcome could not be confirmed.', ['exception_type' => $exception::class]);

            return redirect()->route('admin.dashboard')->with('database_reset_error', 'The reset could not be confirmed. Check the audit trail and application log before retrying.');
        }

        if (! $result['applied']) {
            return to_route('admin.dashboard')->with('database_reset_warning', 'The new reset is blocked by incomplete file cleanup from an earlier reset. Check the application log before retrying. Cleanup reference '.$result['pending_cleanup'].'.');
        }

        $request->session()->regenerate();
        if ($result['pending_cleanup'] !== null) {
            return to_route('admin.dashboard')->with('database_reset_warning', 'The reset was recorded. File cleanup is pending and will retry before the next reset. Cleanup reference '.$result['pending_cleanup'].'.');
        }

        $labels = array_column(array_intersect_key(DatabaseResetService::OPTIONS, array_flip($verified['categories'])), 'label');

        return to_route('admin.dashboard')->with('success', 'Reset complete for '.Arr::join($labels, ', ', ' and ').'.');
    }
}
