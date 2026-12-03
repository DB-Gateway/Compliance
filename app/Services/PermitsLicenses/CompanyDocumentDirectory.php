<?php

namespace App\Services\PermitsLicenses;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\SitePermit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class CompanyDocumentDirectory
{
    // SampleDocumentRenewalSeeder attaches the same specimen PDF to unrelated site permits.
    public const RENEWAL_SAMPLE_SHA256 = 'c80a47dc447f0bf5c8da0197920f442bacc8db6c6b994b4dbb967915acfc6db9';

    public const CATEGORIES = [
        'corporate' => 'Corporate Documents',
        'business_local' => 'Business & Local Permits',
        'dti_insurance' => 'DTI & Insurance',
        'bir_denr' => 'BIR & DENR',
    ];

    public function folders(bool $includeCompletedDealers = false): array
    {
        $companies = Company::with('currentCorporateDocuments')
            ->when($includeCompletedDealers,
                fn (Builder $query) => $query->with(['sites.dealerApplication' => fn ($apps) => $apps->where('status', 'completed')]),
                fn (Builder $query) => $query->with(['sites.currentPermits', 'sites.businessPermitApplications']))
            ->orderBy('legal_name')->get();

        return $companies->map(function (Company $company) use ($includeCompletedDealers) {
            $files = [];
            foreach ($company->currentCorporateDocuments as $doc) {
                if ($includeCompletedDealers && ! in_array($doc->document_type, SitePermit::DND_HANDOFF_TYPES, true)) {
                    continue;
                }
                $url = route('corporate-documents.download', $doc);
                $files[] = $this->entry("corporate-{$doc->id}", $doc->typeLabel(), 'corporate', $doc->downloadName(),
                    $doc->file_path, $url, $doc->created_at?->toDateString()) + [
                        'reference_number' => $doc->document_number,
                        'document_type' => $doc->document_type,
                    ];
            }
            if (! $includeCompletedDealers) {
                foreach ($company->sites as $site) {
                    array_push($files, ...$this->siteFiles($site));
                }
            }

            $code = $company->documentAcronym();
            $presentTypes = $company->currentCorporateDocuments->pluck('document_type');
            $corporateGap = $company->is_active && collect(array_keys(CorporateDocument::SHARED_TYPES))
                ->contains(fn (string $type): bool => ! $presentTypes->contains($type));

            return [
                'key' => (string) $company->id,
                'code' => $code,
                'corporate_gap' => $corporateGap,
                'name' => $company->documentFolderName().($company->is_active ? '' : ' — Archived'),
                'details_url' => route('permits-licenses.company-documents.show', $company),
                'updated_at' => collect($files)->max('updated_at') ?? $company->updated_at?->toDateString(),
                'categories' => $includeCompletedDealers ? [] : collect(self::CATEGORIES)->map(fn ($name, $key) => compact('key', 'name'))->values()->all(),
                'files' => $files,
                'dealer_folders' => $includeCompletedDealers ? $company->sites
                    ->filter(fn ($site) => $site->dealerApplication !== null)
                    ->sortBy('operating_name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->map(fn ($site) => [
                        'key' => (string) $site->dealerApplication->id,
                        'name' => $site->operating_name,
                        'reference' => $site->dealerApplication->reference_code,
                        'url' => route('permits-licenses.company-documents.dealer', [$company, $site->dealerApplication]),
                    ])->values()->all() : [],
            ];
        })->all();
    }

    public function siteFiles(Site $site): array
    {
        $files = [];
        foreach ($site->currentPermits as $permit) {
            if (! $permit->file_path || $permit->file_sha256 === self::RENEWAL_SAMPLE_SHA256) {
                continue;
            }
            $category = match ($permit->permit_type) {
                SitePermit::TYPE_DTI_PERMIT, SitePermit::TYPE_CGLI_INSURANCE, SitePermit::TYPE_PERFORMANCE_BOND => 'dti_insurance',
                SitePermit::TYPE_BIR_REGISTRATION_OCN, SitePermit::TYPE_DEALER_DENR, SitePermit::TYPE_PCO_DENR_ACCREDITATION, SitePermit::TYPE_DEALER_HWGR => 'bir_denr',
                default => 'business_local',
            };
            $files[] = $this->entry("permit-{$permit->id}", $permit->typeLabel().' · '.$site->operating_name, $category,
                $permit->original_file_name, $permit->file_path, route('permits-licenses.sites.permits.download', [$site, $permit]),
                $permit->created_at?->toDateString(), $permit->expiry_date?->toDateString(),
                in_array($permit->permit_type, SitePermit::EXPIRING_TYPES_REQUIRING_DATE, true))
                + ['size' => $permit->file_size, 'version_number' => $permit->version_number, 'uploaded_at' => $permit->created_at?->toDateString(),
                    'reference_number' => $permit->permit_number, 'req_key' => $permit->permit_type === SitePermit::TYPE_PCO_DENR_ACCREDITATION ? 'pco_denr_coa' : $permit->permit_type];
        }
        $application = $site->latestIssuedBusinessPermit();
        if ($application) {
            foreach (['permit' => 'Business Permit', 'receipt' => 'Official Receipt', 'ctc' => 'Certified True Copy'] as $key => $label) {
                if ($application->getAttribute($key.'_file_sha256') === self::RENEWAL_SAMPLE_SHA256) {
                    continue;
                }
                if ($path = $application->getAttribute($key.'_file_path')) {
                    $files[] = $this->entry("business-{$application->id}-{$key}", "{$label} · {$site->operating_name}", 'business_local',
                        $application->getAttribute($key.'_original_file_name'), $path,
                        route('permits-licenses.sites.business-permits.download', [$site, $application, $key]),
                        $application->updated_at?->toDateString(), $key === 'permit' ? ($application->confirmed_expiry_date ?? $application->printed_expiry_date)?->toDateString() : null,
                        $key === 'permit') + ['uploaded_at' => $application->getAttribute(match ($key) {
                            'permit' => 'issued_recorded_at', 'receipt' => 'receipt_recorded_at', 'ctc' => 'ctc_recorded_at',
                        })?->toDateString()];
                }
            }
        }

        return $files;
    }

    private function entry(string $id, string $title, string $category, ?string $name, string $path, string $url,
        ?string $updated, ?string $expiry = null, bool $expires = false): array
    {
        return [
            'id' => $id, 'title' => $title, 'category_key' => $category, 'category_label' => self::CATEGORIES[$category],
            'file_name' => $name ?? basename($path), 'has_expiry' => $expires || $expiry !== null, 'expiry_date' => $expiry,
            'updated_at' => $updated, 'available' => Storage::disk('local')->exists($path),
            'preview_url' => $url.'?preview=1', 'download_url' => $url,
        ];
    }
}
