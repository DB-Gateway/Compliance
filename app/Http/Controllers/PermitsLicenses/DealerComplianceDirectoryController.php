<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SitePermit;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DealerComplianceDirectoryController extends Controller
{
    public function __invoke(Request $request, GreenPrerequisiteEvaluator $evaluator): View
    {
        $filters = [];
        foreach (['search', 'company', 'brand', 'region', 'classification', 'permit_type', 'queue'] as $key) {
            $filters[$key] = trim($request->string($key)->toString());
        }

        $sites = Site::query()->whereHas('dealerApplication')
            ->with(['dealerApplication:id,site_id,reference_code', 'company:id,legal_name', 'branch.brands',
                'currentPermits.uploader', 'currentPermits.addressReviewer', 'prerequisiteDecisions.decider',
                'businessPermitApplications', ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS)])
            ->latest('id')->get();
        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
        $companies = $sites->pluck('company.legal_name', 'company_id')->sort();
        $brands = collect();
        $rows = collect();
        foreach ($sites as $site) {
            $siteBrands = collect($site->branch?->brands)->pluck('name')->push($site->branch?->brand)->filter()->unique();
            $brands = $brands->merge($siteBrands);
            $searchText = implode(' ', [$site->operating_name, $site->reference_code, $site->dealerApplication->reference_code,
                $site->company?->legal_name ?? 'Company not yet selected', $site->city, $siteBrands->implode(' ')]);
            if (($filters['search'] !== '' && ! Str::contains($searchText, $filters['search'], ignoreCase: true))
                || ($filters['company'] !== '' && (string) $site->company_id !== $filters['company'])
                || ($filters['brand'] !== '' && ! $siteBrands->contains($filters['brand']))
                || ($filters['classification'] !== '' && $site->facility_classification !== $filters['classification'])
                || ($filters['region'] !== '' && $site->region !== $filters['region'])) {
                continue;
            }

            $evaluation = $evaluator->evaluate($site, $today);
            $type = $filters['permit_type'];
            $status = $evaluation['items'][$type]['status'] ?? null;
            if ($type !== '' && ($status === 'not_applicable'
                || ($status === null && ! $site->currentPermits->contains('permit_type', $type)
                    && ! ($type === 'business_permit' && $site->businessPermitApplications->isNotEmpty())))) {
                continue;
            }
            $due = $site->expiringPermits($today);
            $expired = $due->filter(fn ($permit) => $permit->isExpired($today))->count();
            $expiring = $due->count() - $expired;
            if (($filters['queue'] === 'pending' && ! $evaluation['blocking_count'])
                || ($filters['queue'] === 'expired' && ! $expired)
                || ($filters['queue'] === 'expiring' && ! $expiring)) {
                continue;
            }
            $rows->push(compact('site', 'evaluation', 'expired', 'expiring'));
        }

        return view('permits-licenses.prototype.dealer-compliance.index', [
            'pageTitle' => 'Dealer Compliance — Permits & Licenses',
            'rows' => $rows->sortBy([['expired', 'desc'], ['expiring', 'desc'], ['evaluation.blocking_count', 'desc']])->values(),
            'total' => $sites->count(),
            'filters' => $filters,
            'companies' => $companies,
            'brands' => $brands->unique()->sort()->values(),
            'regions' => $sites->pluck('region')->filter()->unique()->sort(),
            'classifications' => $sites->pluck('facility_classification')->filter()->unique()->sort(),
            'permitTypes' => ['business_permit' => 'Business Permit'] + SitePermit::TYPES,
        ]);
    }
}
