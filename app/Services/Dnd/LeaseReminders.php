<?php

namespace App\Services\Dnd;

use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

final class LeaseReminders
{
    public const MILESTONES = [3, SiteLease::NOTICE_MONTHS, 9, 12];

    public const MAX_MILESTONE_MONTHS = 12;

    public function dispatch(?User $reader = null): int
    {
        if (! config('compliance.features.dnd_lease_reminders') || ($reader && ! $reader->hasRole(User::ROLE_DND, User::ROLE_SYSTEM_ADMIN))) {
            return 0;
        }

        $today = CarbonImmutable::today(config('compliance.sla.timezone'));
        $shared = Schema::hasColumn('sites', 'current_lease_id');
        $leases = SiteLease::query()
            ->whereBetween(DB::raw(SiteLease::APPLICABLE_END_SQL), [$today->toDateString(), $today->addMonthsNoOverflow(self::MAX_MILESTONE_MONTHS)->endOfDay()])
            ->where(fn (Builder $q) => $q->whereNull('renewal_intent')->orWhere('renewal_intent', '!=', 'end'))
            ->whereHas($shared ? 'linkedSites' : 'site', fn (Builder $q) => $q
                ->where('property_tenure', '!=', 'owned')->whereHas('dealerApplication'));

        if ($reader?->isDnd()) {
            $leases->whereHas($shared ? 'linkedSites' : 'site', fn (Builder $q) => $q->where('property_tenure', '!=', 'owned')->where('created_by', $reader->id));
        } elseif ($reader?->isSystemAdministrator()) {
            $leases->whereDoesntHave($shared ? 'linkedSites' : 'site', fn (Builder $q) => $q
                ->where('property_tenure', '!=', 'owned')->whereHas('creator', fn (Builder $owner) => $owner
                ->where('system_role', User::ROLE_DND)->where('account_status', User::STATUS_ACTIVE)));
        }

        $count = 0;
        foreach ($leases->select('id')->lazyById() as $candidate) {
            $count += DB::transaction(function () use ($candidate, $today, $reader, $shared) {
                $lease = SiteLease::with($shared ? ['linkedSites.creator', 'linkedSites.dealerApplication'] : ['site.creator', 'site.dealerApplication'])->lockForUpdate()->find($candidate->id);
                $site = $shared ? $lease?->linkedSites->sortBy(fn ($site) => $site->isDealerClosed())->first(fn ($site) => $site->property_tenure !== 'owned' && $site->dealerApplication && (! $reader?->isDnd() || $site->created_by === $reader->id)) : $lease?->site;
                $expiry = $lease?->applicableEndDate();
                if (! $expiry || ! $site?->dealerApplication || $site->property_tenure === 'owned' || $lease->renewal_intent === 'end' || $expiry->toDateString() < $today->toDateString()) {
                    return 0;
                }
                $months = $this->currentMilestone($expiry->toImmutable(), $today);
                if ($months === null) {
                    return 0;
                }

                $owner = $site->creator;
                $needsOwner = ! $owner?->isActive() || ! $owner->isDnd();
                $recipients = $needsOwner
                    ? User::where('system_role', User::ROLE_SYSTEM_ADMIN)->where('account_status', User::STATUS_ACTIVE)->get()
                    : collect([$owner]);

                $sent = 0;
                foreach ($recipients as $recipient) {
                    if ($reader === null || $recipient->is($reader)) {
                        $sent += (int) $this->notify($recipient, $lease, $site, $months, $needsOwner);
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
        foreach (self::MILESTONES as $months) {
            if ($today->toDateString() >= $expiry->subMonthsNoOverflow($months)->toDateString()) {
                return $months;
            }
        }

        return null;
    }

    private function notify(User $recipient, SiteLease $lease, Site $site, int $months, bool $needsOwner): bool
    {
        $date = $lease->applicableEndDate()->toDateString();
        $event = $lease->hasPretermination() ? 'lease pre-termination is scheduled for' : 'lease ends on';
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "gw-cms/lease/{$lease->id}/{$date}/{$months}/{$recipient->id}");
        $isExpiringWindow = $months <= SiteLease::NOTICE_MONTHS;
        $action = $needsOwner ? 'Review DND ownership for this site.' : 'Review whether to renew, extend, or end the lease.';
        $notification = $recipient->notifications()->firstOrCreate(['id' => $id->toString()], [
            'type' => 'dnd_lease_expiry',
            'data' => [
                'dealer_application_id' => $site->dealerApplication->id,
                'lease_end_date' => $date,
                'milestone_months' => $months,
                'dealer_name' => $site->operating_name,
                'title' => $isExpiringWindow
                    ? "Lease reminder ({$months} months)"
                    : "Lease advance notice ({$months} months)",
                'message' => "{$site->operating_name} {$event} {$date}. {$action}",
                'severity' => $isExpiringWindow ? 'warning' : 'info',
                'action_url' => route('dnd.dealer-development.edit', [
                    'dealerApplication' => $site->dealerApplication, 'section' => 'lease-details',
                ]).'#lease-renewal-decision',
            ],
        ]);

        return $notification->wasRecentlyCreated;
    }
}
