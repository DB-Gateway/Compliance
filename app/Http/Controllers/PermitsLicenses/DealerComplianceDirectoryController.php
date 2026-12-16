<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Company;
use App\Models\Site;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitDocumentRequests;
use App\Services\PermitsLicenses\PermitLifecycle;
use App\Services\PermitsLicenses\PermitsDashboardActivity;
use App\Support\WorkflowPagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DealerComplianceDirectoryController extends Controller
{
    public function redirectLegacyIndex(Request $request): RedirectResponse
    {
        $filters = $request->only(['search', 'origin', 'readiness', 'dealer', 'document_request', 'stage', 'status']);
        if ($request->filled('company_id')) {
            $filters['company'] = $request->query('company_id');
        }

        return redirect()->route('permits-licenses.dealer-compliance.index', $filters);
    }

    public function __invoke(Request $request, GreenPrerequisiteEvaluator $evaluator, PermitsDashboardActivity $activity): View|RedirectResponse
    {
        $filters = [];
        foreach (['search', 'dealer', 'company', 'brand', 'region', 'classification', 'permit_type', 'queue', 'origin', 'readiness', 'stage', 'status'] as $key) {
            $filters[$key] = trim($request->string($key)->toString());
        }
        $requestType = PermitDocumentRequests::filterType($request->query('document_request'));
        $filters['document_request'] = $requestType;
        $filters['stage'] = match ($filters['stage']) {
            'dnd_documents' => 'dnd-requirements',
            'business_permits' => 'business-permit',
            'bfp_permit' => 'bfp',
            'bir_permit' => 'bir',
            default => $filters['stage'],
        };
        if ($filters['status'] === 'in_progress') {
            $filters['status'] = 'pending';
        }

        $dealerOptions = Site::query()->availableToPermits()->with('dealerApplication.noaFile')->get()
            ->filter->isAvailableToPermits()->pluck('operating_name', 'id')
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
        if ($dealerOptions->isEmpty()) {
            return redirect()->route('permits-licenses.dashboard')->with('permits_entry_blocked', true);
        }

        $sites = Site::query()->availableToPermits()
            ->when($filters['dealer'] !== '', fn ($query) => $query->whereKey((int) $filters['dealer']))
            ->when($filters['company'] !== '', fn ($query) => $query->where('company_id', (int) $filters['company']))
            ->when(isset(Site::ORIGINS[$filters['origin']]), fn ($query) => $query->where('origin_type', $filters['origin']))
            ->when($filters['classification'] !== '', fn ($query) => $query->where('facility_classification', $filters['classification']))
            ->when($filters['region'] !== '', fn ($query) => $query->where('region', $filters['region']))
            ->with([...PermitDocumentRequests::RELATIONS,
                'currentPermits.uploader', 'currentPermits.addressReviewer', 'prerequisiteDecisions.decider',
                'businessPermitApplications', ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS)])
            ->when($filters['brand'] !== '' || $filters['search'] !== '', fn ($query) => $query->with('branch.brands'))
            ->latest('id')->get()->filter->isAvailableToPermits();

        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
        $onboardingCompanies = Company::query()->orderBy('legal_name')->get(['id', 'legal_name']);
        $companies = $onboardingCompanies->pluck('legal_name', 'id');
        $stages = PermitLifecycle::STAGES;
        $statuses = ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed', 'incomplete' => 'Incomplete'];
        $selectedStage = isset($stages[$filters['stage']]) ? $filters['stage'] : null;
        $selectedStatus = isset($statuses[$filters['status']]) ? $filters['status'] : null;
        $rows = collect();
        foreach ($sites as $site) {
            if (($filters['dealer'] !== '' && (string) $site->id !== $filters['dealer'])
                || ($filters['company'] !== '' && (string) $site->company_id !== $filters['company'])
                || (isset(Site::ORIGINS[$filters['origin']]) && $site->origin_type !== $filters['origin'])
                || ($filters['classification'] !== '' && $site->facility_classification !== $filters['classification'])
                || ($filters['region'] !== '' && $site->region !== $filters['region'])) {
                continue;
            }

            if ($filters['brand'] !== '' || $filters['search'] !== '') {
                $siteBrands = collect($site->branch?->brands)->pluck('name')->push($site->branch?->brand)->filter()->unique();
                $searchText = implode(' ', [$site->operating_name, $site->reference_code, $site->dealerApplication?->reference_code,
                    $site->company?->legal_name ?? 'Company not yet selected', $site->city, $site->lease_reference_address, $siteBrands->implode(' ')]);
                if (($filters['brand'] !== '' && ! $siteBrands->contains($filters['brand']))
                    || ($filters['search'] !== '' && ! Str::contains($searchText, $filters['search'], ignoreCase: true))) {
                    continue;
                }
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
            if (($selectedStage !== null || $selectedStatus !== null)
                && ! $this->matchesLifecycleFilters($site, $evaluation, $selectedStage, $selectedStatus)) {
                continue;
            }

            $documentRequests = $requestType === '' ? null : PermitDocumentRequests::forSite($site, $evaluation);
            if ($documentRequests === null || PermitDocumentRequests::matchesFilter($documentRequests, $requestType)) {
                $rows->push(compact('site', 'documentRequests', 'expired', 'expiring', 'evaluation'));
            }
        }

        $rows = $rows->sortBy([['expired', 'desc'], ['expiring', 'desc'], ['evaluation.blocking_count', 'desc']])->values();
        $pagination = WorkflowPagination::fromRows($request, $rows, $filters)->through(function (array $row) use ($activity, $today) {
            $site = $row['site'];
            $row['documentRequests'] ??= PermitDocumentRequests::forSite($site, $row['evaluation']);
            $row['entry'] = $activity->siteRow($site, $row['evaluation'], $site->businessPermitApplications->first(), $today);

            return $row;
        });

        return view('permits-licenses.prototype.dealer-compliance.index', [
            'pageTitle' => 'Permits & Licenses',
            'rows' => $pagination->getCollection(),
            'pagination' => $pagination,
            'total' => $dealerOptions->count(),
            'filters' => $filters,
            'companies' => $companies,
            'stageOptions' => $stages,
            'statusOptions' => $statuses,
            'dealerOptions' => $dealerOptions,
            'requestOptions' => PermitDocumentRequests::FILTER_OPTIONS,
            'onboardingCompanies' => $onboardingCompanies,
            'onboardingAreas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function matchesLifecycleFilters(Site $site, array $evaluation, ?string $stage, ?string $status): bool
    {
        if ($stage === null) {
            $overall = PermitLifecycle::overallStatus($site, $evaluation);
            return $status === 'incomplete' ? $overall !== 'completed' : $status === $overall;
        }

        $stageStatus = PermitLifecycle::filterStatuses($site, $evaluation)->get($stage);

        return $stageStatus !== null && ($status === null || ($status === 'incomplete' ? ! in_array($stageStatus, ['completed', 'optional'], true) : $stageStatus === $status));
    }
}
