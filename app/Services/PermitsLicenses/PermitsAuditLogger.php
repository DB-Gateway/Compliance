<?php

namespace App\Services\PermitsLicenses;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PermitsAuditLogger
{
    public function log(
        Request $request,
        Model $subject,
        string $action,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        /** @var User|null $actor */
        $actor = $request->user();

        AuditLog::create([
            'user_id' => $actor?->id,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'module' => 'Permits & Licenses',
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
