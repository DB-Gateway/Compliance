<?php

namespace App\Services\SalesSupport;

use App\Models\BusinessPermitApplication;
use App\Models\Site;
use App\Services\PermitsLicenses\PermitComplianceStorage;

class LtoBusinessPermitDocuments
{
    public function permitForSite(?Site $site): ?BusinessPermitApplication
    {
        if (! $site) {
            return null;
        }

        return $site->latestIssuedBusinessPermit() ?? ($site->relationLoaded('businessPermitApplications')
            ? $site->businessPermitApplications->first()
            : $site->businessPermitApplications()->first());
    }

    public function forSite(?Site $site): array
    {
        return array_map(function (array $document) use ($site): array {
            $type = $document['type'];
            $document['preview_url'] = $document['available'] ? route('sales-support.business-permits.file', [$site, $type, 'preview' => 1]) : null;
            $document['download_url'] = $document['available'] ? route('sales-support.business-permits.file', [$site, $type]) : null;

            return $document;
        }, $this->requirementsForSite($site));
    }

    public function requirementsForSite(?Site $site): array
    {
        $permit = $this->permitForSite($site);
        $expired = (bool) $permit?->isExpired();
        $permitValid = $permit?->hasValidIssuedPermit() ?? false;

        $files = [];
        foreach (['ctc' => 'Business Permit CTC', 'receipt' => 'Business Permit Receipt'] as $type => $title) {
            $recorded = $type === 'ctc' ? $permit?->hasCtc() : $permit?->hasReceipt();
            $path = $recorded ? $permit->getAttribute($type.'_file_path') : null;
            $available = PermitComplianceStorage::hasFile($path);

            $files[] = [
                'key' => 'business_permit_'.$type,
                'type' => $type,
                'title' => $title,
                'available' => $available,
                'completes_requirement' => $available && $permitValid,
                'expired' => $expired,
                'pending_label' => $available ? 'Permit pending or unavailable' : null,
                'file_name' => $available ? ($permit->getAttribute($type.'_original_file_name') ?: basename($path)) : null,
                'file_path' => $available ? $path : null,
                'updated_at' => $permit?->updated_at?->toDateString(),
            ];
        }

        return $files;
    }
}
