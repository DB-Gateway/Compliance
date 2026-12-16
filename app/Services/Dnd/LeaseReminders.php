<?php

namespace App\Services\Dnd;

use App\Models\SiteLease;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class LeaseReminders
{
    public function dispatch(?User $reader = null): int
    {
        if (! config('compliance.features.dnd_lease_reminders') || ($reader && ! $reader->hasRole(User::ROLE_DND, User::ROLE_SYSTEM_ADMIN))) {
            return 0;
        }

        $today = CarbonImmutable::today(config('compliance.sla.timezone'));
        $leases = SiteLease::query()
            ->whereBetween('end_date', [$today->toDateString(), $today->addYearNoOverflow()->endOfMonth()->endOfDay()])
            ->where(fn (Builder $q) => $q->whereNull('renewal_intent')->orWhere('renewal_intent', '!=', 'end'))
            ->whereHas('site.dealerApplication');

        if ($reader?->isDnd()) {
            $leases->whereHas('site', fn (Builder $q) => $q->where('created_by', $reader->id));
        } elseif ($reader?->isSystemAdministrator()) {
            $leases->whereDoesntHave('site.creator', fn (Builder $q) => $q
                ->where('system_role', User::ROLE_DND)
                ->where('account_status', User::STATUS_ACTIVE));
        }

        $count = 0;
        foreach ($leases->select('id')->lazyById() as $candidate) {
            $count += DB::transaction(function () use ($candidate, $today, $reader) {
                $lease = SiteLease::with(['site.creator', 'site.dealerApplication'])->lockForUpdate()->find($candidate->id);
                $expiry = $lease?->end_date;
                if (! $expiry || ! $lease->site?->dealerApplication || $lease->renewal_intent === 'end' || $expiry->toDateString() < $today->toDateString()) {
                    return 0;
                }
                $months = $this->currentMilestone($expiry->toImmutable(), $today);
                if ($months === null) {
                    return 0;
                }

                $owner = $lease->site->creator;
                $needsOwner = ! $owner?->isActive() || ! $owner->isDnd();
                $recipients = $needsOwner
                    ? User::where('system_role', User::ROLE_SYSTEM_ADMIN)->where('account_status', User::STATUS_ACTIVE)->get()
                    : collect([$owner]);

                $sent = 0;
                foreach ($recipients as $recipient) {
                    if ($reader === null || $recipient->is($reader)) {
                        $sent += (int) $this->notify($recipient, $lease, $months, $needsOwner);
                    }
                }

                return $sent;
            }, 3);
        }

        return $count;
    }

    private function currentMilestone(CarbonImmutable $expiry, CarbonImmutable $today): ?int
    {
        // A newly recorded lease or a missed run receives only the closest reached milestone.
        foreach ([3, 6, 9, 12] as $months) {
            if ($today->toDateString() >= $expiry->subMonthsNoOverflow($months)->toDateString()) {
                return $months;
            }
        }

        return null;
    }

    private function notify(User $recipient, SiteLease $lease, int $months, bool $needsOwner): bool
    {
        $site = $lease->site;
        $date = $lease->end_date->toDateString();
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "gw-cms/lease/{$lease->id}/{$date}/{$months}/{$recipient->id}");
        $action = $needsOwner ? 'Review DND ownership for this site.' : 'Review whether to renew, extend, or end the lease.';
        $notification = $recipient->notifications()->firstOrCreate(['id' => $id->toString()], [
            'type' => 'dnd_lease_expiry',
            'data' => [
                'dealer_application_id' => $site->dealerApplication->id,
                'lease_end_date' => $date,
                'dealer_name' => $site->operating_name,
                'title' => "Lease reminder ({$months} months)",
                'message' => "{$site->operating_name} lease ends on {$date}. {$action}",
                'severity' => 'warning',
                'action_url' => route('dnd.dealer-development.edit', [
                    'dealerApplication' => $site->dealerApplication, 'section' => 'lease-details',
                ]).'#lease-renewal-decision',
            ],
        ]);

        return $notification->wasRecentlyCreated;
    }
}
