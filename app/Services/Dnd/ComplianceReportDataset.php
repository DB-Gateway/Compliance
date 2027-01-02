<?php

namespace App\Services\Dnd;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteLease;
use Carbon\CarbonImmutable;

final class ComplianceReportDataset
{
    public function asOf(?CarbonImmutable $today = null): CarbonImmutable
    {
        return ($today ?? CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila')))->startOfDay();
    }

    /**
     * Build the live DND-only dataset rows.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(?CarbonImmutable $today = null): array
    {
        $today = $this->asOf($today);

        $applications = DealerApplication::query()
            ->whereHas('site')
            ->with(['site.company', 'site.lease'])
            ->orderBy('id')
            ->get();

        $leaseSiteCounts = [];
        foreach ($applications as $app) {
            $site = $app->site;
            if (! $site || $site->property_tenure === Site::TENURE_OWNED || ! $site->current_lease_id) {
                continue;
            }
            if (($site->dealer_operational_status ?? Site::DEALER_STATUS_ACTIVE) !== Site::DEALER_STATUS_ACTIVE) {
                continue;
            }
            $leaseId = (int) $site->current_lease_id;
            $leaseSiteCounts[$leaseId] = ($leaseSiteCounts[$leaseId] ?? 0) + 1;
        }

        $statusLabels = DealerDevelopmentController::statusLabels();
        $rows = [];

        foreach ($applications as $app) {
            $site = $app->site;
            if (! $site) {
                continue;
            }

            $isOwned = $site->property_tenure === Site::TENURE_OWNED;
            $lease = $isOwned ? null : $site->lease;
            $leaseId = $lease ? (int) $lease->id : null;
            $expiry = $lease?->applicableEndDate();

            $rows[] = [
                'id' => (int) $app->id,
                'referenceCode' => $app->reference_code,
                'dealer' => $site->operating_name ?: ($app->reference_code ?: 'Dealer #'.$app->id),
                'dealerUrl' => $app->status === 'completed'
                    ? route('dnd.dealer-development.completed', $app)
                    : route('dnd.dealer-development.edit', $app),
                'company' => $site->company?->legal_name ?: 'Unassigned',
                'region' => filled($site->region) ? $site->region : 'Region not recorded',
                'city' => $site->city ?: ($lease?->city ?: 'Not recorded'),
                'facilityClass' => $site->facility_classification ?: 'Not recorded',
                'facilityType' => Site::FACILITY_TYPES[$site->facility_type] ?? 'Not recorded',
                'facilityHub' => filled($site->facility_hub) ? $site->facility_hub : 'Standalone',
                'ownership' => $isOwned ? 'Owned' : 'Leased',
                'dealerStatus' => $site->dealer_operational_status === Site::DEALER_STATUS_CLOSED ? 'Closed' : 'Active',
                'applicationStatus' => $statusLabels[$app->status] ?? 'Pending',
                'currentStage' => $app->current_stage === 'lease-details' && $isOwned
                    ? 'Site Details'
                    : (DealerApplication::LIFECYCLE_SECTIONS[$app->current_stage] ?? 'Dealer Information'),
                'leaseId' => $leaseId,
                'leaseUrl' => $lease ? route('dnd.dealer-development.leases.show', $lease) : null,
                'leaseStatus' => $this->resolveLeaseStatus($isOwned, $lease, $expiry, $today),
                'renewalIntent' => $this->resolveRenewalIntent($isOwned, $lease),
                'expiryWindow' => $this->resolveExpiryWindow($isOwned, $expiry, $today),
                'leaseTermBand' => $this->resolveLeaseTermBand($isOwned, $lease, $expiry, $today),
                'preTerminated' => $lease ? $lease->hasPretermination() : false,
                'sharedLease' => $leaseId !== null && ($leaseSiteCounts[$leaseId] ?? 0) > 1,
                'leaseExpiry' => $expiry?->toDateString(),
                'remainingValidityDays' => $expiry ? (int) $today->diffInDays($expiry->startOfDay(), false) : null,
                'remainingValidityLabel' => $lease ? (LeaseDirectory::termOverview($lease, $today)['validity'] ?? null) : null,
                'monthlyRent' => ($amounts = $lease ? LeaseRent::amounts($lease, $today) : null) && $amounts['current_rent'] !== null
                    ? (float) $amounts['current_rent']
                    : null,
                'cumulativeRent' => $amounts && $amounts['cumulative_rent'] !== null
                    ? (float) $amounts['cumulative_rent']
                    : null,
            ];
        }

        return $rows;
    }

    private function resolveLeaseStatus(bool $isOwned, ?SiteLease $lease, ?CarbonImmutable $expiry, CarbonImmutable $today): string
    {
        if ($isOwned || ! $lease || ! $lease->start_date || ! $expiry) {
            return 'Not available';
        }

        $todayDate = $today->toDateString();
        $startDate = $lease->start_date->toDateString();
        $endDate = $expiry->toDateString();
        $noticeDate = SiteLease::noticeCutoff($today)->toDateString();

        return match (true) {
            $endDate < $todayDate => 'Expired',
            $startDate > $todayDate => 'Active',
            $endDate <= $noticeDate => 'Expiring',
            default => 'Active',
        };
    }

    private function resolveRenewalIntent(bool $isOwned, ?SiteLease $lease): ?string
    {
        if ($isOwned || ! $lease) {
            return null;
        }

        return match ($lease->renewal_intent) {
            'renew' => 'Renew Lease',
            'extend' => 'Extend Lease',
            'end' => 'End Lease',
            default => null,
        };
    }

    private function resolveExpiryWindow(bool $isOwned, ?CarbonImmutable $expiry, CarbonImmutable $today): ?string
    {
        if ($isOwned || ! $expiry) {
            return null;
        }

        return match (true) {
            $expiry->lt($today) => 'Expired',
            $expiry->lte($today->addMonthsNoOverflow(3)) => '≤ 3 mos',
            $expiry->lte($today->addMonthsNoOverflow(6)) => '≤ 6 mos',
            $expiry->lte($today->addMonthsNoOverflow(12)) => '≤ 12 mos',
            default => '> 12 mos',
        };
    }

    private function resolveLeaseTermBand(bool $isOwned, ?SiteLease $lease, ?CarbonImmutable $expiry, CarbonImmutable $today): ?string
    {
        if ($isOwned || ! $lease || ! $lease->start_date || ! $expiry || $expiry->lte($lease->start_date)) {
            return null;
        }

        $termStart = $lease->start_date->toImmutable()->shiftTimezone($today->timezone);
        $end = $expiry->toDateString();

        return match (true) {
            $end < $termStart->addMonthsNoOverflow(12)->toDateString() => '< 1 yr',
            $end < $termStart->addMonthsNoOverflow(36)->toDateString() => '1–3 yrs',
            $end < $termStart->addMonthsNoOverflow(60)->toDateString() => '3–5 yrs',
            default => '5+ yrs',
        };
    }
}
