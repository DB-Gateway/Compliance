<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Company;
use App\Models\Site;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitDocumentRequests;
use App\Services\PermitsLicenses\PermitsDashboardActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DealerComplianceDirectoryController extends Controller
{
    public function redirectLegacyIndex(Request $request): RedirectResponse
    {
        $filters = $request->only(['search', 'origin', 'readiness']);
        if ($request->filled('company_id')) {
            $filters['company'] = $request->query('company_id');
        }

        return redirect()->route('permits-licenses.dealer-compliance.index', $filters);
    }

    public function __invoke(Request $request, GreenPrerequisiteEvaluator $evaluator, PermitsDashboardActivity $activity): View|RedirectResponse
    {
        $filters = [];
        foreach (['search', 'company', 'brand', 'region', 'classification', 'permit_type', 'queue', 'origin', 'readiness', 'stage', 'status'] as $key) {
            $filters[$key] = trim($request->string($key)->toString());
        }
        $requestOptions = ['all' => 'All open requests'] + PermitDocumentRequests::TYPES;
        $requestType = $request->query('document_request');
        $requestType = is_string($requestType) && isset($requestOptions[$requestType]) ? $requestType : '';
        $filters['document_request'] = $requestType;

        $sites = Site::query()
            ->with([...PermitDocumentRequests::RELATIONS, 'branch.brands',
                'currentPermits.uploader', 'currentPermits.addressReviewer', 'prerequisiteDecisions.decider',
                'businessPermitApplications', ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS)])
            ->latest('id')->get();

        if ($sites->isEmpty()) {
            return redirect()->route('permits-licenses.dashboard')->with('permits_entry_blocked', true);
        }

        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
        $companies = $sites->pluck('company.legal_name', 'company_id')->filter()->sort();
        $stages = ['dnd_documents' => 'DND Documents', 'business_permits' => 'Business Permits', 'bfp_permit' => 'BFP Permit',
            'bir_permit' => 'BIR Permit', 'other_permits' => 'Other Permits'];
        $statuses = ['not_started' => 'Not Started', 'in_progress' => 'In Progress', 'completed' => 'Completed'];
        $rows = collect();
        foreach ($sites as $site) {
            $siteBrands = collect($site->branch?->brands)->pluck('name')->push($site->branch?->brand)->filter()->unique();
            $searchText = implode(' ', [$site->operating_name, $site->reference_code, $site->dealerApplication?->reference_code,
                $site->company?->legal_name ?? 'Company not yet selected', $site->city, $site->lease_reference_address, $siteBrands->implode(' ')]);
            if (($filters['search'] !== '' && ! Str::contains($searchText, $filters['search'], ignoreCase: true))
                || ($filters['company'] !== '' && (string) $site->company_id !== $filters['company'])
                || (isset(Site::ORIGINS[$filters['origin']]) && $site->origin_type !== $filters['origin'])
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
            $matchesReadiness = match ($filters['readiness']) {
                'ready' => $evaluation['ready_for_business_permit'],
                'blocked' => ! $evaluation['ready_for_business_permit'],
                'expiring' => $due->isNotEmpty(),
                'address_pending' => $evaluation['address_pending_count'] > 0,
                default => true,
            };
            $expired = $due->filter(fn ($permit) => $permit->isExpired($today))->count();
            $expiring = $due->count() - $expired;
            if (! $matchesReadiness
                || ($filters['queue'] === 'pending' && ! $evaluation['blocking_count'])
                || ($filters['queue'] === 'expired' && ! $expired)
                || ($filters['queue'] === 'expiring' && ! $expiring)) {
                continue;
            }
            $entry = $activity->siteRow($site, $evaluation, $site->businessPermitApplications->first(), $today);
            $applicable = collect($entry['progress'])->reject(fn ($state) => $state === 'Not Applicable');
            $completed = $applicable->filter(fn ($state) => $state === 'Completed')->count();
            $totalStages = $applicable->count();
            $currentStage = $applicable->reject(fn ($state) => $state === 'Completed')->keys()->first();
            $workflowStatus = match (true) {
                $completed === $totalStages => 'completed',
                $completed > 0 || $applicable->contains('In Progress') => 'in_progress',
                default => 'not_started',
            };
            if ((isset($stages[$filters['stage']]) && $currentStage !== $stages[$filters['stage']])
                || (isset($statuses[$filters['status']]) && $workflowStatus !== $filters['status'])) {
                continue;
            }

            $documentRequests = PermitDocumentRequests::forSite($site, $evaluation);
            $openRequests = match ($requestType) {
                '' => true,
                'all' => $documentRequests['received']['count'] > 0 || $documentRequests['sent']['count'] > 0,
                default => $documentRequests[$requestType]['count'] > 0,
            };
            if ($openRequests) {
                $rows->push(compact('site', 'entry', 'documentRequests', 'expired', 'expiring', 'evaluation'));
            }
        }

        return view('permits-licenses.prototype.dealer-compliance.index', [
            'pageTitle' => 'Permits & Licenses',
            'rows' => $rows->sortBy([['expired', 'desc'], ['expiring', 'desc'], ['evaluation.blocking_count', 'desc']])->values(),
            'total' => $sites->count(),
            'filters' => $filters,
            'companies' => $companies,
            'stageOptions' => $stages,
            'statusOptions' => $statuses,
            'requestOptions' => $requestOptions,
            'onboardingCompanies' => Company::orderBy('legal_name')->get(['id', 'legal_name']),
            'onboardingAreas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
