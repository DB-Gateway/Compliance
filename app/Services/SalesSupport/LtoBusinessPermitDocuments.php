<?php

namespace App\Services\SalesSupport;

use App\Models\BusinessPermitApplication;
use App\Models\Site;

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
        $permit = $this->permitForSite($site);
        $expired = (bool) $permit?->isExpired();

        $files = [];
        foreach (['ctc' => 'Business Permit CTC', 'receipt' => 'Business Permit Receipt'] as $type => $title) {
            $available = $type === 'ctc' ? $permit?->hasCtc() : $permit?->hasReceipt();
            $path = $available ? $permit->getAttribute($type.'_file_path') : null;

            $files[] = [
                'key' => 'business_permit_'.$type,
                'title' => $title,
                'available' => (bool) $available,
                'expired' => $expired,
                'file_name' => $available ? ($permit->getAttribute($type.'_original_file_name') ?: basename($path)) : null,
                'file_path' => $path,
                'updated_at' => $permit?->updated_at?->toDateString(),
                'preview_url' => $available ? route('sales-support.business-permits.file', [$site, $type, 'preview' => 1]) : null,
                'download_url' => $available ? route('sales-support.business-permits.file', [$site, $type]) : null,
            ];
        }

        return $files;
    }
}
