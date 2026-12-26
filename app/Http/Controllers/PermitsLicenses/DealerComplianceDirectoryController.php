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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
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
        foreach (['search', 'dealer', 'company', 'brand', 'region', 'classification', 'permit_type', 'queue', 'origin', 'readiness', 'stage', 'status', 'submit_documents', 'receive_documents'] as $key) {
            $filters[$key] = trim($request->string($key)->toString());
        }
        $requestType = PermitDocumentRequests::filterType($request->query('document_request'));
        $filters['document_request'] = $requestType;
        $updatedOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom range'];
        $updated = $request->query('updated');
        $filters['updated'] = is_string($updated) && isset($updatedOptions[$updated]) ? $updated : '';
        if ($filters['updated'] === 'custom' && validator($request->query(), [
            'updated_from' => 'required|string|date_format:Y-m-d', 'updated_to' => 'required|string|date_format:Y-m-d|after_or_equal:updated_from',
        ])->fails()) $filters['updated'] = '';
        $filters['updated_from'] = $filters['updated'] === 'custom' ? $request->query('updated_from') : '';
        $filters['updated_to'] = $filters['updated'] === 'custom' ? $request->query('updated_to') : '';
        $sort = TableSort::resolve($request, ['reference', 'dealer_status', 'dealer', 'received', 'sent', 'updated', 'progress']);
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

        $disk = Storage::disk('local');
        $fileAvailability = [];
        $fileExists = function (string $path) use ($disk, &$fileAvailability): bool {
            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };

        $availableSites = Site::query()->availableToPermits()
            ->with(['dealerApplication:id,site_id,reference_code,updated_at,status,bp_status,bp_file_id,noa_status,noa_file_id,other_docs_dispatched',
                'dealerApplication.noaFile:id,site_id,file_path'])
            ->latest('id')->get()->filter(fn (Site $site) => $site->isAvailableToPermits($fileExists));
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
        $sites->loadMissing([
            ...PermitDocumentRequests::RELATIONS,
            'currentPermits',
            'prerequisiteDecisions',
            'businessPermitApplications',
        ]);
        $dndSites = $sites->filter->isDndProposal();
        if ($dndSites->isNotEmpty()) {
            $dndSites->loadMissing(array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS));
        }

        $today = $day = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        [$updatedStart, $updatedEnd] = match ($filters['updated']) {
            'today' => [$day, $day->addDay()], 'yesterday' => [$day->subDay(), $day],
            '7d' => [$day->subDays(6), $day->addDay()], '30d' => [$day->subDays(29), $day->addDay()],
            'month' => [$day->startOfMonth(), $day->addDay()], 'last_month' => [$day->startOfMonth()->subMonth(), $day->startOfMonth()],
            'custom' => [CarbonImmutable::parse($filters['updated_from'], $day->timezone), CarbonImmutable::parse($filters['updated_to'], $day->timezone)->addDay()],
            default => [null, null],
        };
        $onboardingCompanies = Company::query()->orderBy('legal_name')->get(['id', 'legal_name']);
        $companies = $onboardingCompanies->pluck('legal_name', 'id');
        $stages = PermitLifecycle::STAGES;
        $statuses = ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed', 'incomplete' => 'Incomplete'];
        $selectedStage = isset($stages[$filters['stage']]) ? $filters['stage'] : null;
        $selectedStatus = isset($statuses[$filters['status']]) ? $filters['status'] : null;
        $rows = collect();
        foreach ($sites as $site) {
            $evaluation = $evaluator->evaluateLoaded($site, $today, $fileExists);
            $entry = $updatedStart ? $activity->siteRow($site, $evaluation, $site->businessPermitApplications->first(), $today) : null;
            if ($updatedStart && (! $entry['updated'] || $entry['updated'] < $updatedStart || $entry['updated'] >= $updatedEnd)) continue;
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

            $documentRequests = $requestType === '' && $filters['submit_documents'] === '' && $filters['receive_documents'] === '' ? null : PermitDocumentRequests::forSite($site, $evaluation, availableToPermits: true, fileExists: $fileExists);
            if ($documentRequests !== null) {
                $submitMatches = match ($filters['submit_documents']) {
                    'pending' => PermitDocumentRequests::matchesFilter($documentRequests, 'submit_pending'),
                    'completed' => PermitDocumentRequests::matchesFilter($documentRequests, 'received_completed'),
                    default => true,
                };
                $receiveMatches = match ($filters['receive_documents']) {
                    'pending' => $documentRequests['sent']['count'] > 0,
                    'completed' => PermitDocumentRequests::matchesFilter($documentRequests, 'sent_completed'),
                    default => true,
                };
                if (! $submitMatches || ! $receiveMatches) continue;
            }
            if ($documentRequests === null || PermitDocumentRequests::matchesFilter($documentRequests, $requestType)) {
                $rows->push(compact('site', 'documentRequests', 'expired', 'expiring', 'evaluation', 'entry'));
            }
        }

        $rows = $rows->sortBy([['expired', 'desc'], ['expiring', 'desc'], ['evaluation.blocking_count', 'desc']])->values();
        if (in_array($sort['column'], ['received', 'sent', 'updated', 'progress'], true)) {
            $rows = $rows->map(function (array $row) use ($activity, $today, $fileExists) {
                $site = $row['site'];
                $row['documentRequests'] ??= PermitDocumentRequests::forSite($site, $row['evaluation'], availableToPermits: true, fileExists: $fileExists);
                $row['entry'] = $activity->siteRow($site, $row['evaluation'], $site->businessPermitApplications->first(), $today);
                return $row;
            });
        }
        $rows = TableSort::apply($rows, $sort, [
            'reference' => fn ($row) => $row['site']->dealerApplication?->reference_code ?? $row['site']->reference_code,
            'dealer_status' => fn ($row) => $row['site']->isDealerClosed() ? 'Closed' : 'Active',
            'dealer' => fn ($row) => $row['site']->operating_name,
            'received' => fn ($row) => $row['documentRequests']['received']['count'] + $row['documentRequests']['lto_received']['count'],
            'sent' => fn ($row) => collect($row['documentRequests']['sent']['documents'])->where('passes_gate', true)->count(),
            'updated' => fn ($row) => $row['entry']['updated']?->getTimestamp(),
            'progress' => fn ($row) => count(array_filter($row['entry']['progress'], fn ($state) => $state === 'Completed')),
        ], fn ($row) => $row['site']->reference_code);
        $pagination = WorkflowPagination::fromRows($request, $rows, $filters + TableSort::query($sort))->through(function (array $row) use ($activity, $today, $fileExists) {
            $site = $row['site'];
            $row['documentRequests'] ??= PermitDocumentRequests::forSite($site, $row['evaluation'], availableToPermits: true, fileExists: $fileExists);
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
            'updatedOptions' => $updatedOptions,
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
