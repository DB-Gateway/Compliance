<?php

namespace App\Services\SalesSupport;

use App\Models\BusinessPermitApplication;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LtoBusinessPermitDocuments
{
    public function permitForSite(?Site $site, bool $lock = false): ?BusinessPermitApplication
    {
        if (! $site) {
            return null;
        }

        if ($lock) {
            $applications = $site->businessPermitApplications()->lockForUpdate();

            return (clone $applications)->where('status', BusinessPermitApplication::STATUS_ISSUED)->first()
                ?? $applications->first();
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

    public function requirementsForSite(?Site $site, bool $lock = false): array
    {
        $permit = $this->permitForSite($site, $lock);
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
                'permit_application_id' => $permit?->id,
                'title' => $title,
                'available' => $available,
                'completes_requirement' => $available && $permitValid,
                'expired' => $expired,
                'pending_label' => $available ? 'Permit pending or unavailable' : null,
                'file_name' => $available ? ($permit->getAttribute($type.'_original_file_name') ?: basename($path)) : null,
                'file_path' => $available ? $path : null,
                'uploaded_at' => $available ? \Illuminate\Support\Carbon::createFromTimestamp(Storage::disk('local')->lastModified($path))->timezone('Asia/Manila')->format('F j, Y \a\t g:i A') : null,
                'updated_at' => $permit?->updated_at?->toDateString(),
            ];
        }

        return $files;
    }

    public function snapshot(LtoAccreditation $accreditation, int $cycle, array $requirements, array &$createdPaths): array
    {
        $disk = Storage::disk('local');
        $evidence = [];
        foreach ($requirements as $document) {
            $type = $document['type'];
            $path = "compliance-evidence/lto-renewals/site-{$accreditation->site_id}/{$accreditation->id}/{$cycle}/{$type}-".Str::uuid();
            $createdPaths[] = $path;
            abort_unless($disk->copy($document['file_path'], $path), 503, 'Business Permit evidence could not be archived.');
            $evidence[$type] = [
                'permit_application_id' => $document['permit_application_id'],
                'name' => $document['file_name'],
                'path' => $path,
            ];
        }

        return $evidence;
    }
}
