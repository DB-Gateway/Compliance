<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    use HasFactory;

    public const MODULE_AUTHENTICATION = 'Authentication';

    public const MODULE_ADMINISTRATION = 'Administration';

    public const MODULE_AREAS_BRANCHES = 'Areas & Branches';

    public const MODULE_DEALER_DEVELOPMENT = 'Dealer Development';

    public const MODULE_PERMITS_LICENSES = 'Permits & Licenses';

    public const MODULE_SALES_SUPPORT = 'Sales Support';

    public const MODULE_SYSTEM = 'System';

    public const ACTION_LOGS_CLEARED = 'audit_logs_cleared';

    /** @var array<string, string> */
    public const MODULES = [
        self::MODULE_AUTHENTICATION => 'Authentication',
        self::MODULE_ADMINISTRATION => 'Administration',
        self::MODULE_AREAS_BRANCHES => 'Areas & Branches',
        self::MODULE_DEALER_DEVELOPMENT => 'Dealer Development',
        self::MODULE_PERMITS_LICENSES => 'Permits & Licenses',
        self::MODULE_SALES_SUPPORT => 'Sales Support',
        self::MODULE_SYSTEM => 'System',
    ];

    /** @var array<string, list<string>> */
    public const MODULE_ALIASES = [
        self::MODULE_ADMINISTRATION => [self::MODULE_ADMINISTRATION, 'User Management'],
        self::MODULE_SALES_SUPPORT => [self::MODULE_SALES_SUPPORT, 'sales_support'],
    ];

    /** @var array<string, string> */
    public const CATEGORIES = [
        'security' => 'Security & Access',
        'compliance' => 'Compliance Operations',
        'master_data' => 'Organization & Master Data',
        'critical' => 'Critical & Destructive',
    ];

    /** @var list<string> */
    public const CRITICAL_ACTIONS = [
        'user_deleted',
        'user_password_reset',
        'account_suspended',
        'account_deactivated',
        'branch_deleted',
        'database_reset',
        'business_permit_lgu_correction_flagged',
        'audit_logs_exported',
        self::ACTION_LOGS_CLEARED,
    ];

    /** @var array<string, string> */
    private const ACTION_LABELS = [
        'user_logged_in' => 'Signed In',
        'user_logged_out' => 'Signed Out',
        'password_changed' => 'Password Changed',
        'profile_updated' => 'Profile Updated',
        'user_created' => 'User Created',
        'user_updated' => 'User Updated',
        'user_role_changed' => 'User Role Changed',
        'user_access_changed' => 'User Access Changed',
        'user_deleted' => 'User Deleted',
        'user_imported' => 'User Imported',
        'user_password_reset' => 'Password Reset',
        'account_suspended' => 'Account Suspended',
        'account_deactivated' => 'Account Deactivated',
        'account_reactivated' => 'Account Reactivated',
        'area_created' => 'Area Created',
        'brand_created' => 'Brand Created',
        'branch_created' => 'Branch Created',
        'branch_updated' => 'Branch Updated',
        'branch_deleted' => 'Branch Deleted',
        'company_created' => 'Company Registered',
        'company_deactivated' => 'Company Deactivated',
        'company_updated' => 'Company Updated',
        'dealer_application_created' => 'Dealer Application Created',
        'dealer_application_updated' => 'Dealer Application Updated',
        'dealer_application_completed' => 'Dealer Application Completed',
        'lease_renewal_decision' => 'Lease Renewal Decision',
        'corporate_document_uploaded' => 'Corporate Document Uploaded',
        'site_created' => 'Site Registered',
        'site_updated' => 'Site Updated',
        'site_permit_uploaded' => 'Site Permit Uploaded',
        'site_permit_renewed' => 'Site Permit Renewed',
        'site_permit_address_confirmed' => 'Permit Address Confirmed',
        'prerequisite_decision_updated' => 'Prerequisite Decision Updated',
        'business_permit_started' => 'Business Permit Started',
        'business_permit_recorded' => 'Business Permit Recorded',
        'business_permit_submitted' => 'Business Permit Submitted',
        'business_permit_lgu_correction_flagged' => 'LGU Correction Flagged',
        'business_permit_issued' => 'Business Permit Issued',
        'business_permit_address_confirmed' => 'Business Permit Address Confirmed',
        'business_permit_receipt_recorded' => 'Business Permit Receipt Recorded',
        'business_permit_ctc_recorded' => 'Business Permit CTC Recorded',
        'lto_item_saved' => 'LTO Requirement Saved',
        'lto_accreditation_recorded' => 'LTO Accreditation Recorded',
        'database_reset' => 'Operational Data Reset',
        'audit_logs_exported' => 'Audit Logs Exported',
        self::ACTION_LOGS_CLEARED => 'Past Audit Logs Cleared',
    ];

    /** @var list<string> */
    private const HIDDEN_DIFF_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'secret',
        'api_key',
    ];

    protected $fillable = [
        'user_id',
        'subject_type',
        'subject_id',
        'action',
        'module',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function canonicalModule(?string $module): string
    {
        $trimmed = trim((string) $module);
        if ($trimmed === '') {
            return self::MODULE_SYSTEM;
        }

        foreach (self::MODULE_ALIASES as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (strcasecmp($trimmed, $alias) === 0) {
                    return $canonical;
                }
            }
        }

        return self::MODULES[$trimmed] ?? $trimmed;
    }

    /**
     * Return all raw database module values corresponding to a canonical module.
     *
     * @return list<string>
     */
    public static function rawModulesForCanonical(string $canonical): array
    {
        return self::MODULE_ALIASES[$canonical] ?? [$canonical];
    }

    public static function actionLabel(?string $action): string
    {
        $key = trim((string) $action);
        if ($key === '') {
            return 'System Activity';
        }

        return self::ACTION_LABELS[$key] ?? Str::headline($key);
    }

    public static function actionBadgeVariant(?string $action): string
    {
        $key = strtolower(trim((string) $action));

        if ($key === '') {
            return 'neutral';
        }

        if (str_contains($key, 'delete') || str_contains($key, 'suspend') || in_array($key, ['account_deactivated', 'database_reset', self::ACTION_LOGS_CLEARED], true)) {
            return 'danger';
        }

        if (str_contains($key, 'reset') || str_contains($key, 'correction') || str_contains($key, 'renew') || $key === 'password_changed') {
            return 'in-progress';
        }

        if (
            str_contains($key, 'created')
            || str_contains($key, 'imported')
            || str_contains($key, 'completed')
            || str_contains($key, 'issued')
            || str_contains($key, 'confirmed')
            || $key === 'user_logged_in'
        ) {
            return 'resolved';
        }

        if (
            str_contains($key, 'updated')
            || str_contains($key, 'saved')
            || str_contains($key, 'uploaded')
            || str_contains($key, 'submitted')
            || str_contains($key, 'recorded')
            || str_contains($key, 'started')
            || str_contains($key, 'exported')
        ) {
            return 'info';
        }

        return 'neutral';
    }

    public static function subjectLabel(?string $subjectType, mixed $subjectId): ?string
    {
        if (! is_string($subjectType) || trim($subjectType) === '') {
            return null;
        }

        $shortName = Str::headline(class_basename($subjectType));

        if ($subjectId !== null && $subjectId !== '') {
            return "{$shortName} #{$subjectId}";
        }

        return $shortName;
    }

    /**
     * Build a structured, safe field-level diff between old_values and new_values.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @return list<array{key: string, label: string, before: string, after: string, changed: bool}>
     */
    public static function changeDiff(?array $oldValues, ?array $newValues): array
    {
        $old = is_array($oldValues) ? $oldValues : [];
        $new = is_array($newValues) ? $newValues : [];
        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));

        $rows = [];
        foreach ($keys as $key) {
            if (! is_string($key) || in_array(strtolower($key), self::HIDDEN_DIFF_KEYS, true)) {
                continue;
            }

            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $beforeVal = $hasOld ? $old[$key] : null;
            $afterVal = $hasNew ? $new[$key] : null;

            $changed = $hasOld && $hasNew
                ? $beforeVal !== $afterVal
                : ($hasOld !== $hasNew);

            $rows[] = [
                'key' => $key,
                'label' => Str::headline($key),
                'before' => $hasOld ? self::formatDiffValue($beforeVal) : '—',
                'after' => $hasNew ? self::formatDiffValue($afterVal) : '—',
                'changed' => $changed,
            ];
        }

        // Show changed fields first so reviewers immediately see what mutated.
        usort($rows, fn (array $a, array $b) => ($b['changed'] <=> $a['changed']));

        return $rows;
    }

    public static function summarizeUserAgent(?string $userAgent): ?string
    {
        $ua = trim((string) $userAgent);
        if ($ua === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') && ! str_contains($ua, 'Chrome/') => 'Safari',
            str_contains($ua, 'Symfony') || str_contains($ua, 'Laravel') => 'Application Client',
            default => 'Browser',
        };

        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} on {$os}" : $browser;
    }

    private static function formatDiffValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            if ($value === []) {
                return 'None';
            }

            if (array_is_list($value) && collect($value)->every(fn ($item) => is_scalar($item) || $item === null)) {
                return implode(', ', array_map(fn ($item) => (string) $item, $value));
            }

            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '—';
        }

        return (string) $value;
    }
}
