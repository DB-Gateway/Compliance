<?php

namespace App\Services\SalesSupport;

use App\Models\LtoAccreditation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class LtoExpiryReminders
{
    public function dispatch(): int
    {
        if (! config('compliance.features.dealer_operational_status') || ! config('compliance.features.sales_support') || ! config('compliance.features.workflow_notifications')) {
            return 0;
        }

        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        $recipients = User::query()->where('system_role', User::ROLE_SALES_SUPPORT)
            ->where('account_status', User::STATUS_ACTIVE)->get();
        $sent = 0;
        LtoAccreditation::query()->with('site')->dueForRenewal($today)->eachById(function ($accreditation) use ($recipients, $today, &$sent): void {
            $sent += DB::transaction(function () use ($accreditation, $recipients, $today): int {
                $record = LtoAccreditation::query()->with('site')->lockForUpdate()->find($accreditation->id);
                if (! $record?->site || ! $record->expires_on || $record->expires_on->toDateString() > $today->addDays(LtoAccreditation::RENEWAL_NOTICE_DAYS)->toDateString()) {
                    return 0;
                }
                $expiry = $record->expires_on->toDateString();
                $verb = $expiry < $today->toDateString() ? 'expired' : 'expires';
                $created = 0;
                foreach ($recipients as $recipient) {
                    $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "gw-cms/lto-expiry/{$record->id}/{$expiry}/{$recipient->id}");
                    $notification = $recipient->notifications()->firstOrCreate(['id' => $id->toString()], [
                        'type' => 'lto_expiry',
                        'data' => [
                            'title' => 'LTO accreditation expiry',
                            'message' => "{$record->site->operating_name} LTO accreditation {$verb} on {$expiry}.",
                            'site_id' => $record->site_id, 'site_name' => $record->site->operating_name,
                            'expiry_date' => $expiry, 'severity' => 'warning',
                            'action_url' => route('sales-support.renewals.show', $record),
                        ],
                    ]);
                    $created += (int) $notification->wasRecentlyCreated;
                }

                return $created;
            });
        });

        return $sent;
    }
}
