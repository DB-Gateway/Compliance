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
use App\Support\TableSort;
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
        $sort = TableSort::resolve($request, ['reference', 'dealer', 'received', 'sent', 'updated', 'progress']);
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

        $availableSites = Site::query()->availableToPermits()
            ->with(['dealerApplication:id,site_id,reference_code,updated_at,status,bp_status,bp_file_id,noa_status,noa_file_id,other_docs_dispatched',
                'dealerApplication.noaFile:id,site_id,file_path'])
            ->latest('id')->get()->filter->isAvailableToPermits();
        if ($availableSites->isEmpty()) {
            return redirect()->route('permits-licenses.dashboard')->with('permits_entry_blocked', true);
        }

        $dealerOptions = $availableSites->pluck('operating_name', 'id')->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $sites = $availableSites->filter(fn (Site $site) => ($filters['dealer'] === '' || (string) $site->id === $filters['dealer'])
            && ($filters['company'] === '' || (string) $site->company_id === $filters['company'])
            && (! isset(Site::ORIGINS[$filters['origin']]) || $site->origin_type === $filters['origin'])
            && ($filters['classification'] === '' || $site->facility_classification === $filters['classification'])
            && ($filters['region'] === '' || $site->region === $filters['region']));

        if ($filters['brand'] !== '' || $filters['search'] !== '') {
            $sites->loadMissing(['company:id,legal_name,is_active', 'branch.brands']);
            $sites = $sites->filter(function (Site $site) use ($filters): bool {
                $siteBrands = collect($site->branch?->brands)->pluck('name')->push($site->branch?->brand)->filter()->unique();
                $searchText = implode(' ', [$site->operating_name, $site->reference_code, $site->dealerApplication?->reference_code,
                    $site->company?->legal_name ?? 'Company not yet selected', $site->city, $site->lease_reference_address, $siteBrands->implode(' ')]);

                return ($filters['brand'] === '' || $siteBrands->contains($filters['brand']))
                    && ($filters['search'] === '' || Str::contains($searchText, $filters['search'], ignoreCase: true));
            });
        }
        $sites->loadMissing([...PermitDocumentRequests::RELATIONS,
            'currentPermits.uploader:id,name', 'currentPermits.addressReviewer:id,name', 'prerequisiteDecisions.decider:id,name',
            'businessPermitApplications', ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS)]);

        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
        $onboardingCompanies = Company::query()->orderBy('legal_name')->get(['id', 'legal_name']);
        $companies = $onboardingCompanies->pluck('legal_name', 'id');
        $stages = PermitLifecycle::STAGES;
        $statuses = ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed', 'incomplete' => 'Incomplete'];
        $selectedStage = isset($stages[$filters['stage']]) ? $filters['stage'] : null;
        $selectedStatus = isset($statuses[$filters['status']]) ? $filters['status'] : null;
        $rows = collect();
        foreach ($sites as $site) {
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
        if (in_array($sort['column'], ['received', 'sent', 'updated', 'progress'], true)) {
            $rows = $rows->map(function (array $row) use ($activity, $today) {
                $site = $row['site'];
                $row['documentRequests'] ??= PermitDocumentRequests::forSite($site, $row['evaluation']);
                $row['entry'] = $activity->siteRow($site, $row['evaluation'], $site->businessPermitApplications->first(), $today);
                return $row;
            });
        }
        $rows = TableSort::apply($rows, $sort, [
            'reference' => fn ($row) => $row['site']->dealerApplication?->reference_code ?? $row['site']->reference_code,
            'dealer' => fn ($row) => $row['site']->operating_name,
            'received' => fn ($row) => $row['documentRequests']['received']['count'] + $row['documentRequests']['lto_received']['count'],
            'sent' => fn ($row) => $row['documentRequests']['sent']['count'],
            'updated' => fn ($row) => $row['entry']['updated']?->getTimestamp(),
            'progress' => fn ($row) => count(array_filter($row['entry']['progress'], fn ($state) => $state === 'Completed')),
        ], fn ($row) => $row['site']->reference_code);
        $pagination = WorkflowPagination::fromRows($request, $rows, $filters + TableSort::query($sort))->through(function (array $row) use ($activity, $today) {
            $site = $row['site'];
            $row['documentRequests'] ??= PermitDocumentRequests::forSite($site, $row['evaluation']);
            $row['entry'] ??= $activity->siteRow($site, $row['evaluation'], $site->businessPermitApplications->first(), $today);

            return $row;
        });

        return view('permits-licenses.prototype.dealer-compliance.index', [
            'pageTitle' => 'Permits & Licenses',
            'rows' => $pagination->getCollection(),
            'pagination' => $pagination,
            'total' => $dealerOptions->count(),
            'filters' => $filters,
            'sort' => $sort,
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
