<?php

namespace App\Services\PermitsLicenses;

use App\Models\Site;
use App\Models\SitePermit;
use Illuminate\Support\Collection;

final class PermitLifecycle
{
    public const STAGES = [
        'dnd-requirements' => 'Requirements from DND',
        'business-permit' => 'Business Permit',
        'bfp' => 'BFP Certificate',
        'sanitary' => 'Sanitary Permit',
        'building-inspection' => 'Building Inspection Certificate',
        'dti' => 'DTI Permit',
        'insurance' => 'Insurance - CGLI',
        'bir' => 'BIR Registration',
        'denr' => 'DENR',
    ];

    public static function forSite(Site $site, array $evaluation): array
    {
        $items = collect($evaluation['items'])->reject(
            fn (array $item) => $item['status'] === 'not_applicable' && $item['is_auto_resolved']
        );
        $statuses = [];
        $dnd = $items->only(SitePermit::DND_HANDOFF_TYPES);
        $statuses['dnd-requirements'] = match (true) {
            $dnd->every('passes_gate', true) => 'completed',
            $dnd->contains('passes_gate', true) => 'pending',
            default => 'not-started',
        };

        $recorded = self::recordedBusinessPermitStatus($site);
        $statuses['business-permit'] = $recorded !== 'issued' && ! $evaluation['ready_for_business_permit']
            ? 'locked' : $recorded;

        $groups = [
            'bfp' => [SitePermit::TYPE_BFP_FSIC],
            'sanitary' => [SitePermit::TYPE_SANITARY_PERMIT],
            'building-inspection' => [SitePermit::TYPE_BUILDING_INSPECTION],
            'dti' => [SitePermit::TYPE_DTI_PERMIT],
            'denr' => [SitePermit::TYPE_DEALER_DENR, SitePermit::TYPE_PCO_DENR_ACCREDITATION, SitePermit::TYPE_DEALER_HWGR],
        ];
        foreach ($groups as $stage => $keys) {
            $states = $items->only($keys)->pluck('status')->all();
            if ($states === []) {
                continue;
            }
            $statuses[$stage] = array_diff($states, ['not_applicable']) === []
                ? 'optional'
                : self::visibleStatus(self::sectionProgress($states));
        }

        if ($evaluation['dti_renewal']['required']) {
            $statuses['insurance'] = match ($evaluation['dti_renewal']['cgli']['status']) {
                'not_applicable' => 'optional',
                'valid' => 'completed',
                'missing' => 'not-started',
                default => 'pending',
            };
        }
        $statuses['bir'] = match ($evaluation['site_bir']['status']) {
            'recorded' => 'completed',
            'missing' => 'not-started',
            default => 'pending',
        };

        return $statuses;
    }

    public static function filterStatuses(Site $site, array $evaluation): Collection
    {
        return collect(self::forSite($site, $evaluation))->map(fn (string $state) => match ($state) {
            'issued' => 'completed',
            'locked' => self::recordedBusinessPermitStatus($site) === 'pending' ? 'pending' : 'not_started',
            'not-started' => 'not_started',
            default => $state,
        });
    }

    public static function overallStatus(Site $site, array $evaluation): string
    {
        return self::overallStatusFor(self::filterStatuses($site, $evaluation));
    }

    public static function overallStatusFor(Collection $statuses): string
    {
        $applicable = $statuses->reject(fn (string $state) => $state === 'optional');

        return match (true) {
            $applicable->every(fn (string $state) => $state === 'completed') => 'completed',
            $applicable->contains('completed') || $applicable->contains('pending') => 'pending',
            default => 'not_started',
        };
    }

    public static function recordedBusinessPermitStatus(Site $site): string
    {
        $record = $site->currentBusinessPermitPackage();

        return match (true) {
            $record?->isIssued() => 'issued',
            $record !== null => 'pending',
            default => 'not-started',
        };
    }

    public static function sectionProgress(array $states): string
    {
        if (array_diff($states, ['valid', 'not_applicable']) === []) {
            return 'completed';
        }

        $activeStates = in_array('locked', $states, true)
            ? ['expired', 'incomplete', 'address_pending']
            : ['valid', 'not_applicable', 'expired', 'address_pending', 'incomplete', 'rating_needed'];

        return array_intersect($states, $activeStates) !== [] ? 'incomplete' : 'pending';
    }

    private static function visibleStatus(string $progress): string
    {
        return match ($progress) {
            'completed' => 'completed',
            'incomplete' => 'pending',
            default => 'not-started',
        };
    }
}
