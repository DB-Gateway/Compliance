<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\ListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuditLogCleanupController extends Controller
{
    public const MONTHS = [1, 3, 6, 12];

    public const ALL = 'all';

    public function review(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasFullAccess() && Schema::hasColumn('audit_logs', 'created_at'), 403);
        $request->session()->forget('audit_cleanup');

        $validator = Validator::make($request->only('months', 'password'), [
            'months' => ['required', Rule::in([self::ALL, ...self::MONTHS])],
            'password' => ['required', 'string', 'current_password'],
        ], [
            'months.required' => 'Choose which audit logs to clear.',
            'months.in' => 'Choose one of the listed cleanup options.',
            'password.current_password' => 'Enter your current administrator password.',
        ]);
        if ($validator->fails()) {
            return to_route('admin.audit-logs.index', ['cleanup' => 'start'])
                ->withErrors($validator, 'auditCleanup')->withInput($request->only('months'));
        }

        $scope = $validator->validated()['months'];
        $clearAll = $scope === self::ALL;
        $timezone = ListFilters::timezone();
        $cutoff = $clearAll ? null : Carbon::today($timezone)->subMonthsNoOverflow((int) $scope);
        $cutoffUtc = $cutoff?->copy()->utc()->toDateTimeString();
        $matches = $this->eligible($cutoffUtc)->selectRaw('COUNT(*) AS entry_count, MAX(id) AS last_id')->toBase()->first();

        $request->session()->put('audit_cleanup', [
            'user_id' => $request->user()->id,
            'token' => bin2hex(random_bytes(32)),
            'expires' => now()->addMinutes(5)->timestamp,
            'months' => $clearAll ? self::ALL : (int) $scope,
            'before_date' => $cutoff?->toDateString(),
            'timezone' => $timezone,
            'cutoff_utc' => $cutoffUtc,
            'count' => (int) $matches->entry_count,
            'last_id' => (int) $matches->last_id,
        ]);

        return to_route('admin.audit-logs.index', ['cleanup' => 'review']);
    }

    public function destroy(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()?->hasFullAccess() && Schema::hasColumn('audit_logs', 'created_at'), 403);
        $review = $request->session()->pull('audit_cleanup');
        $confirmation = $request->input('confirmation');
        if (! $review || $review['user_id'] !== $request->user()->id || $review['expires'] <= now()->timestamp
            || ! is_string($confirmation) || ! hash_equals($review['token'], $confirmation)) {
            return to_route('admin.audit-logs.index', ['cleanup' => 'start'])
                ->withErrors(['password' => 'Verify your password again to review the cleanup.'], 'auditCleanup')
                ->withInput(['months' => $review['months'] ?? '']);
        }

        $deleted = DB::transaction(function () use ($review, $auditLogger, $request): int {
            $deleted = $this->eligible($review['cutoff_utc'])->where('id', '<=', $review['last_id'])->delete();
            if ($deleted > 0) {
                $clearAll = $review['months'] === self::ALL;
                $auditLogger->record(
                    action: AuditLog::ACTION_LOGS_CLEARED,
                    module: AuditLog::MODULE_SYSTEM,
                    description: $clearAll
                        ? sprintf('Cleared %s across all dates.', $this->entryCount($deleted))
                        : sprintf('Cleared %s before %s (%s).', $this->entryCount($deleted), $review['before_date'], $review['timezone']),
                    newValues: [
                        'deleted_count' => $deleted,
                        'scope' => $clearAll ? self::ALL : 'retention',
                        'before_date' => $review['before_date'],
                        'timezone' => $review['timezone'],
                        'retention_months' => $clearAll ? null : $review['months'],
                    ],
                    request: $request,
                );
            }

            return $deleted;
        }, 3);

        return to_route('admin.audit-logs.index')->with(
            $deleted > 0 ? 'success' : 'audit_cleanup_notice',
            $deleted > 0 ? ucfirst($this->entryCount($deleted)).' cleared.' : 'No matching audit logs remained to clear.',
        );
    }

    private function eligible(?string $cutoffUtc): Builder
    {
        // Keep reset records that are used to recover interrupted file cleanup.
        return AuditLog::query()
            ->when($cutoffUtc !== null, fn (Builder $query) => $query->where('created_at', '<', $cutoffUtc))
            ->whereNotIn('action', ['database_reset', AuditLog::ACTION_LOGS_CLEARED]);
    }

    private function entryCount(int $count): string
    {
        return number_format($count).' audit log '.Str::plural('entry', $count);
    }
}
