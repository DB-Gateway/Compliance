<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'secret',
        'api_key',
    ];

    /**
     * Record a compliance or administrative audit event.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        string $action,
        string $module,
        string $description,
        ?Model $subject = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
        ?User $actor = null,
    ): AuditLog {
        $resolvedRequest = $request ?? (app()->bound('request') ? app('request') : null);
        if (! $resolvedRequest instanceof Request) {
            $resolvedRequest = null;
        }

        $resolvedActor = $actor ?? ($resolvedRequest?->user() instanceof User ? $resolvedRequest->user() : null);

        return AuditLog::create([
            'user_id' => $resolvedActor?->id,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'action' => $action,
            'module' => AuditLog::canonicalModule($module),
            'description' => $description,
            'old_values' => $this->sanitize($oldValues),
            'new_values' => $this->sanitize($newValues),
            'ip_address' => $resolvedRequest?->ip(),
            'user_agent' => $resolvedRequest?->userAgent(),
        ]);
    }

    /**
     * Strip sensitive credential or token keys recursively.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $clean = [];
        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitize($value) : $value;
        }

        return $clean;
    }
}
