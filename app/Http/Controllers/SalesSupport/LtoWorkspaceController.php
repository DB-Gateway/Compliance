<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\LtoPreset;
use App\Models\Site;
use App\Models\User;
use App\Notifications\LtoInventoryNotification;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\AuditLogger;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\SalesSupport\LtoBusinessPermitDocuments;
use App\Services\SalesSupport\LtoPrintableApplication;
use App\Services\SalesSupport\LtoSignedFormReader;
use App\Support\DirectorySearch;
use App\Support\TableSort;
use App\Support\WorkflowPagination;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LtoWorkspaceController extends Controller
{
    private const LEGACY_DEALERSHIP = [
        'operating_name' => 'Gateway Motors Cebu South',
        'legal_name' => 'Gateway Fairviews Motor Corp.',
        'company_code' => 'legacy',
        'reference_code' => LtoDraftItem::REFERENCE,
        'facility_classification' => '3S Dealership',
        'address' => 'Lot 4, South Road Properties, Brgy. Mambaling, Cebu City, 6000 Cebu',
    ];

    private const EMPTY_MESSAGES = [
        'all' => 'No LTO activity yet.',
        'applications' => 'No new LTO applications yet.',
        'renewals' => 'No LTO renewals yet.',
        'expiring' => 'No expiring accreditations on record.',
        'expired' => 'No expired accreditations on record.',
        'request_permits' => 'No open requests to Permits & Licenses.',
        'request_inventory' => 'No open requests to Inventory.',
        'request_completed' => 'No completed requests.',
        'request_pending' => 'No pending documents to receive.',
    ];

    private const WORKFLOW_PROGRESS = ['pending' => 'Pending', 'completed' => 'Completed'];

    private const RENEWAL_STATUSES = ['active' => 'Active', 'expiring' => 'Expiring', 'expired' => 'Expired'];

    public function __construct(private readonly LtoBusinessPermitDocuments $businessPermits) {}

    public function dashboard(Request $request): View
    {
        $activity = $request->query('activity');
        $filter = is_string($activity) && isset(self::EMPTY_MESSAGES[$activity]) ? $activity : 'all';
        $enabled = config('compliance.features.sales_support');
        $applications = $enabled ? $this->applicationEntries($request) : collect();
        $renewals = $enabled
            ? $this->renewalProgress($this->renewalEntries($request, LtoAccreditation::with('site.company')->whereHas('site')->get()), completionOnly: true)
            : collect();
        $requestApplications = $this->applicationProgress($applications, collect(LtoDraftItem::sections()));
        $requests = $requestApplications->filter(fn ($row) => $row['has_lto_permit_request'])
            ->map(fn ($row) => [
                'site_id' => $row['site_id'], 'type' => 'applications', 'key' => $row['reference_code'],
                'complete' => $this->businessPermitRequest($row['reference_code'], $row['saved_keys'])['count'] === 0,
            ])->values();
        foreach ($renewals as $renewal) {
            $task = $renewal['inventory_task'];
            if ($task?->requested_at) {
                $requests->push(['site_id' => $renewal['site']->id, 'type' => 'renewals', 'key' => $renewal['id'], 'complete' => (bool) $task->hasSignedFile()]);
            }
        }
        $sentRequestCounts = [
            'permits' => $requests->where('type', 'applications')->where('complete', false)->count(),
            'inventory' => $requests->where('type', 'renewals')->where('complete', false)->count(),
            'completed' => $requests->where('complete', true)->count(),
        ];
        $expired = $renewals->where('status', 'expired');
        $expiring = $renewals->where('status', 'expiring');
        $recentRenewals = $renewals->filter(fn ($row) => $row['status'] !== 'active' || $row['has_draft']
            || (str_starts_with($filter, 'request_') && $row['inventory_task']?->requested_at));
        $activityRows = $applications->map(fn ($row) => [
            ...$row,
            'type' => 'applications',
        ])->values()->concat($recentRenewals->map(fn ($row) => [
            ...$row,
            'type' => 'renewals',
        ]))->sortByDesc('updated_at');

        $requestActivity = $requests->filter(fn (array $item) => match ($filter) {
            'request_permits' => $item['type'] === 'applications' && ! $item['complete'],
            'request_inventory' => $item['type'] === 'renewals' && ! $item['complete'],
            'request_pending' => ! $item['complete'],
            'request_completed' => $item['complete'],
            default => false,
        })->keyBy(fn (array $item) => $item['type'].':'.$item['key']);

        $rows = match ($filter) {
            'all' => $activityRows,
            'expiring', 'expired' => $activityRows->where('type', 'renewals')->where('status', $filter),
            'request_permits', 'request_inventory', 'request_pending', 'request_completed' => $activityRows->filter(function (array $row) use ($requestActivity): bool {
                $key = $row['type'] === 'applications' ? $row['reference_code'] : $row['id'];

                return $requestActivity->has($row['type'].':'.$key);
            }),
            default => $activityRows->where('type', $filter),
        };
        $pagination = WorkflowPagination::fromRows($request, $rows, $filter === 'all' ? [] : ['activity' => $filter], 5)
            ->fragment('recent-activity');
        $page = $pagination->getCollection();
        $visibleApplications = $this->applicationProgress($page->where('type', 'applications')->keyBy('reference_code'), collect(LtoDraftItem::sections()));
        $visibleRenewals = $this->renewalProgress($page->where('type', 'renewals')->keyBy('id'));

        return view('sales-support.dashboard', [
            'pageTitle' => 'Sales Support Dashboard',
            'workspaceEnabled' => $enabled,
            'expiringCount' => $expiring->count(),
            'expiredCount' => $expired->count(),
            'sentRequestCounts' => $sentRequestCounts,
            'activityCounts' => ['all' => $activityRows->count(), 'applications' => $applications->count(), 'renewals' => $recentRenewals->count()],
            'workflowCounts' => [
                'applications' => $this->workflowCounts($applications),
                'renewals' => $this->workflowCounts($renewals),
            ],
            'activityRows' => $page->map(fn ($row) => $row['type'] === 'applications'
                ? [...$visibleApplications[$row['reference_code']], 'type' => 'applications', 'url' => route('sales-support.applications.create', ['dealer' => $row['reference_code']])]
                : [...$visibleRenewals[$row['id']], 'url' => route('sales-support.renewals.show', $row['id'])]),
            'pagination' => $pagination,
            'filter' => $filter,
            'emptyMessage' => self::EMPTY_MESSAGES[$filter],
        ]);
    }

    private function workflowCounts(Collection $rows): array
    {
        $counts = $rows->countBy('workflow_progress');

        return ['pending' => $counts->get('pending', 0), 'completed' => $counts->get('completed', 0)];
    }

    private function applicationEntries(Request $request): Collection
    {
        $drafts = $this->drafts($request)
            ->where('reference', 'not like', LtoDraftItem::RENEWAL_PREFIX.'%')
            ->latest('updated_at')->orderByDesc('id')
            ->get(['reference', 'item_key', 'files', 'updated_at'])->toBase()->groupBy('reference');
        $dealers = DealerApplication::with(['site.company', 'site.lease', 'bpFile', 'noaFile'])
            ->where(fn (Builder $query) => $query->whereIn('reference_code', $drafts->keys())
                ->orWhere(fn (Builder $eligible) => $eligible->where('noa_status', 'signed_and_notarized')->whereNotNull('noa_file_id')))
            ->orderBy('id')->get()->toBase()->keyBy('reference_code');
        $disk = Storage::disk('local');
        $fileAvailability = [];
        $fileExists = function (string $path) use ($disk, &$fileAvailability): bool {
            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };
        foreach ($dealers as $dealer) {
            $dealer->site?->setRelation('dealerApplication', $dealer);
        }

        $applications = $drafts->reject(fn ($saved, $reference) => $dealers->has($reference)
            && ! $dealers->get($reference)->site?->isAvailableToPermits($fileExists))->map(function ($saved, $reference) use ($dealers, $fileExists) {
                $dealer = $dealers->get($reference);

                return [
                    ...$this->dealership($reference, $dealer),
                    'dealer' => $dealer,
                    'requestable' => $dealer?->canRequestCompanyDocuments($fileExists) ?? false,
                    'saved' => $saved->keyBy('item_key'),
                    'workflow_progress' => $saved->firstWhere('item_key', LtoDraftItem::ACCREDITATION_KEY)?->hasRequiredEvidence() ? 'completed' : 'pending',
                    'updated_at' => $saved->first()->updated_at->timezone('Asia/Manila'),
                ];
            });

        foreach ($dealers->except($drafts->keys()) as $dealer) {
            if (! $dealer->site || ! $dealer->canRequestCompanyDocuments($fileExists)) {
                continue;
            }

            $applications->put($dealer->reference_code, [
                ...$this->dealership($dealer->reference_code, $dealer),
                'dealer' => $dealer,
                'requestable' => true,
                'saved' => collect(),
                'workflow_progress' => 'pending',
                'updated_at' => $dealer->updated_at->timezone('Asia/Manila'),
            ]);
        }

        return $applications->sortByDesc('updated_at');
    }

    private function applicationProgress(Collection $entries, Collection $sections): Collection
    {
        (new ModelCollection($entries->pluck('dealer.site')->filter()->all()))->loadMissing([
            'businessPermitApplications', 'currentPermits.uploader', 'currentPermits.addressReviewer',
            'prerequisiteDecisions.decider', ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS),
        ]);

        $evaluator = app(GreenPrerequisiteEvaluator::class);
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));

        return $entries->map(function (array $entry) use ($sections, $evaluator, $today): array {
            $savedKeys = $entry['saved']->except(LtoDraftItem::ACCREDITATION_KEY)->filter->hasRequiredEvidence()->keys();
            if ($entry['reference_code'] !== LtoDraftItem::REFERENCE) {
                $savedKeys = $this->withBusinessPermitKeys($savedKeys, $entry['dealer']?->site);
            }
            $progress = $this->sectionProgress($sections, $savedKeys);
            $pending = $sections->filter(fn ($section) => $progress[$section['title']] !== 'Completed');
            $status = $entry['saved']->isEmpty() ? 'not-started' : ($pending->isEmpty() ? 'ready' : 'in-progress');
            $hasLtoPermitRequest = $entry['requestable']
                && $entry['dealer']?->site
                && $evaluator->evaluateLoaded($entry['dealer']->site, $today)['ready_for_business_permit'];
            $showPermitRequest = ! $entry['dealer'] || $hasLtoPermitRequest;
            $siteId = $entry['dealer']?->site_id;
            unset($entry['dealer'], $entry['requestable'], $entry['saved']);

            return [
                ...$entry,
                'status' => $status,
                'stage' => $pending->keys()->first(),
                'completed_sections' => $sections->count() - $pending->count(),
                'total_sections' => $sections->count(),
                'progress' => $progress,
                'saved_keys' => $savedKeys,
                'has_lto_permit_request' => $hasLtoPermitRequest,
                'show_permit_request' => $showPermitRequest,
                'site_id' => $siteId,
            ];
        });

    }

    public function applications(Request $request): View
    {
        $sections = collect(LtoDraftItem::sections());
        $applications = $this->applicationEntries($request);
        $allCompanies = Company::query()->orderBy('legal_name')->pluck('legal_name', 'id')
            ->mapWithKeys(fn (string $name, int|string $id) => [(string) $id => $name]);
        $options = [
            'dealer' => $applications->pluck('operating_name', 'reference_code')->sort(SORT_NATURAL | SORT_FLAG_CASE)->all(),
            'company' => $allCompanies
                ->union($applications->pluck('legal_name', 'company_code')->filter())
                ->sort()
                ->all(),
            'stage' => $sections->map(fn ($section) => $section['title'])->all(),
            'status' => ['not-started' => 'Not started', 'in-progress' => 'In progress', 'ready' => 'Ready'],
            'progress' => self::WORKFLOW_PROGRESS,
        ];
        $search = $request->query('search');
        $filters = ['search' => is_string($search) ? trim($search) : ''];
        foreach ($options as $name => $choices) {
            $value = $request->query($name);
            $filters[$name] = is_string($value) && isset($choices[$value]) ? $value : '';
        }
        $filters['receive_documents'] = in_array($request->query('receive_documents'), ['pending', 'completed'], true) ? $request->query('receive_documents') : '';
        $updatedOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom range'];
        $updated = $request->query('updated');
        $filters['updated'] = is_string($updated) && isset($updatedOptions[$updated]) ? $updated : '';
        if ($filters['updated'] === 'custom' && validator($request->query(), ['updated_from' => 'required|date_format:Y-m-d', 'updated_to' => 'required|date_format:Y-m-d|after_or_equal:updated_from'])->fails()) {
            $filters['updated'] = '';
        }
        $filters['updated_from'] = $filters['updated'] === 'custom' ? $request->query('updated_from') : '';
        $filters['updated_to'] = $filters['updated'] === 'custom' ? $request->query('updated_to') : '';
        $day = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        [$start, $end] = match ($filters['updated']) {
            'today' => [$day, $day->addDay()], 'yesterday' => [$day->subDay(), $day],
            '7d' => [$day->subDays(6), $day->addDay()], '30d' => [$day->subDays(29), $day->addDay()],
            'month' => [$day->startOfMonth(), $day->addDay()], 'last_month' => [$day->startOfMonth()->subMonth(), $day->startOfMonth()],
            'custom' => [CarbonImmutable::parse($filters['updated_from'], $day->timezone), CarbonImmutable::parse($filters['updated_to'], $day->timezone)->addDay()],
            default => [null, null],
        };
        $sort = TableSort::resolve($request, ['reference', 'dealer_status', 'dealer', 'requests', 'updated', 'progress'], 'updated', 'desc');

        $matching = $applications->filter(fn ($application) => ($filters['search'] === '' || Str::contains(implode(' ', [
            $application['reference_code'], $application['operating_name'], $application['legal_name'],
        ]), $filters['search'], ignoreCase: true))
            && in_array($filters['dealer'], ['', $application['reference_code']], true)
            && in_array($filters['company'], ['', $application['company_code']], true)
            && in_array($filters['progress'], ['', $application['workflow_progress']], true)
            && (! $start || ($application['updated_at'] >= $start && $application['updated_at'] < $end))
        );
        $requiresProgress = $filters['stage'] !== '' || $filters['status'] !== '' || $filters['receive_documents'] !== '' || in_array($sort['column'], ['requests', 'progress'], true);
        if ($requiresProgress) {
            $matching = $this->applicationProgress($matching, $sections)
                ->filter(fn ($application) => in_array($filters['stage'], ['', $application['stage']], true)
                    && in_array($filters['status'], ['', $application['status']], true));
            if ($filters['receive_documents'] !== '') {
                $matching = $matching->filter(function ($application) use ($filters) {
                    if (! $application['show_permit_request']) {
                        return false;
                    }
                    $count = $this->businessPermitRequest($application['reference_code'], $application['saved_keys'])['count'];

                    return $filters['receive_documents'] === 'pending' ? $count > 0 : $application['has_lto_permit_request'] && $count === 0;
                });
            }
        }
        $matching = TableSort::apply($matching, $sort, [
            'reference' => fn ($row) => $row['reference_code'],
            'dealer_status' => fn ($row) => $row['dealer_status'] ?? '—',
            'dealer' => fn ($row) => $row['operating_name'],
            'requests' => fn ($row) => collect($this->businessPermitRequest($row['reference_code'], $row['saved_keys'])['documents'])->where('passes_gate', true)->count(),
            'updated' => fn ($row) => $row['updated_at']?->getTimestamp(),
            'progress' => fn ($row) => $row['completed_sections'],
        ], fn ($row) => $row['reference_code']);
        $sortQuery = $request->has('sort_by') ? TableSort::query($sort) : ($request->query('sort') === 'asc' ? ['sort' => 'asc'] : []);
        $pagination = WorkflowPagination::fromRows($request, $matching, $filters + $sortQuery);
        $visible = $requiresProgress ? $pagination->getCollection() : $this->applicationProgress($pagination->getCollection(), $sections);

        return view('sales-support.applications.index', [
            'pageTitle' => 'LTO Application',
            'filters' => $filters,
            'sort' => $sort,
            'options' => $options,
            'updatedOptions' => $updatedOptions,
            'total' => $applications->count(),
            'hasApplications' => $applications->isNotEmpty(),
            'applications' => $visible->keyBy('reference_code')->map(fn ($entry) => [
                ...$entry,
                'document_request' => $this->businessPermitRequest($entry['reference_code'], $entry['saved_keys']),
            ]),
            'pagination' => $pagination,
        ]);
    }

    public function createApplication(Request $request): View|RedirectResponse
    {
        if ($request->query('dealer') === null) {
            $started = $this->drafts($request)->distinct()->pluck('reference');
            $dealers = $this->eligibleDealers($started);
            if ($dealers->isEmpty()) {
                return redirect()->route('sales-support.applications.index', $request->only('search', 'company', 'stage', 'status'))
                    ->with('lto_create_blocked', true);
            }

            return view('sales-support.applications.select-dealer', [
                'dealers' => $dealers->sortBy(fn (DealerApplication $dealer) => $dealer->site->operating_name),
            ]);
        }

        $reference = $this->reference($request);
        $saved = $this->drafts($request)->where('reference', $reference)->get();
        $dealer = DealerApplication::with(['site.company', 'site.businessPermitApplications', 'bpFile'])->where('reference_code', $reference)->first();
        if ($saved->isEmpty()) {
            $this->ensureEligible($dealer);
        } elseif ($dealer) {
            abort_unless($dealer->site?->isAvailableToPermits(), 403);
        }
        $businessPermitDocuments = $this->businessPermits->forSite($dealer?->site);
        $savedPresentation = $this->mergeBusinessPermitSaved(
            $saved->mapWithKeys(fn ($row) => [$row->item_key => $row->presentation()]),
            $businessPermitDocuments,
        );

        return view('sales-support.applications.create', [
            'permitSiteId' => $dealer?->site_id,
            'dealerClosed' => config('compliance.features.dealer_operational_status') && ($dealer?->site?->isDealerClosed() ?? false),
            'pageTitle' => 'New LTO Application',
            'sections' => LtoDraftItem::sections(),
            'fields' => LtoDraftItem::FIELDS,
            'saved' => $savedPresentation,
            'businessPermitDocuments' => $businessPermitDocuments,
            'businessPermitValidity' => $this->businessPermits->validityForSite($dealer?->site),
            'autoDate' => now('Asia/Manila')->toDateString(),
            'dealership' => $this->dealership($reference, $dealer),
            'directoryRepresentativePresets' => $this->directoryRepresentativePresets(),
            'directorySecretaryPresets' => $this->directorySecretaryPresets(),
        ]);
    }

    private function dealership(string $reference, ?DealerApplication $dealer): array
    {
        if ($reference === LtoDraftItem::REFERENCE) {
            return self::LEGACY_DEALERSHIP;
        }
        $site = $dealer?->site;

        return [
            'reference_code' => $reference,
            'dealer_status' => $site ? ($site->isDealerClosed() ? 'Closed' : 'Active') : '—',
            'operating_name' => $site?->operating_name ?? 'DND dealer unavailable',
            'company_code' => (string) $site?->company_id,
            'legal_name' => $site?->company?->legal_name ?? '',
            'facility_classification' => $site?->facility_classification,
            'address' => $site?->lease?->site_address,
        ];
    }

    private function directoryRepresentativePresets(): array
    {
        $disk = Storage::disk('local');

        return LtoPreset::forCategory(LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE)
            ->orderBy('name')
            ->get()
            ->map(function (LtoPreset $preset) use ($disk): array {
                $preset->ensureFixturesOnDisk();
                $docs = collect($preset->id_documents ?? [])
                    ->filter(static fn ($doc): bool => is_array($doc))
                    ->map(function (array $doc) use ($preset, $disk): array {
                        $path = (string) ($doc['path'] ?? '');
                        $mime = (string) ($doc['mime'] ?? ($path !== '' && $disk->fileExists($path) ? ($disk->mimeType($path) ?: 'application/octet-stream') : 'application/octet-stream'));
                        $id = (string) ($doc['id'] ?? 'doc');
                        $name = (string) ($doc['name'] ?? basename($path));

                        $size = $doc['size'] ?? ($path !== '' && $disk->fileExists($path) ? $disk->size($path) : null);

                        return [
                            'id' => $id,
                            'name' => $name,
                            'is_image' => str_starts_with($mime, 'image/'),
                            'is_pdf' => $mime === 'application/pdf' || Str::endsWith(Str::lower($name), '.pdf'),
                            'size_label' => $size !== null ? ($size >= 1048576 ? number_format($size / 1048576, 1).' MB' : ($size >= 1024 ? number_format($size / 1024, 0).' KB' : $size.' B')) : null,
                            'available' => $path !== '' && $disk->fileExists($path),
                            'preview_url' => route('sales-support.documents.presets.file', [$preset, 'id', $id, 'preview' => 1]),
                            'download_url' => route('sales-support.documents.presets.file', [$preset, 'id', $id, 'download' => 1]),
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'id' => 'dir-'.$preset->id,
                    'preset_id' => $preset->id,
                    'is_directory' => true,
                    'is_default' => (bool) $preset->is_default,
                    'representative' => $preset->name,
                    'designation' => (string) ($preset->designation ?? ''),
                    'residential_address' => (string) ($preset->residential_address ?? ''),
                    'has_id_documents' => $docs !== [],
                    'id_count' => count($docs),
                    'id_documents' => $docs,
                    'update_url' => route('sales-support.documents.presets.update', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $preset]),
                    'delete_url' => route('sales-support.documents.presets.destroy', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $preset]),
                ];
            })
            ->all();
    }

    private function directorySecretaryPresets(): array
    {
        $disk = Storage::disk('local');

        return LtoPreset::forCategory(LtoPreset::CATEGORY_CORPORATE_SECRETARY)
            ->orderBy('name')
            ->get()
            ->map(function (LtoPreset $preset) use ($disk): array {
                $preset->ensureFixturesOnDisk();

                $format = static function (array $doc, string $kind) use ($preset, $disk): array {
                    $path = (string) ($doc['path'] ?? '');
                    $mime = (string) ($doc['mime'] ?? ($path !== '' && $disk->fileExists($path) ? ($disk->mimeType($path) ?: 'application/octet-stream') : 'application/octet-stream'));
                    $id = (string) ($doc['id'] ?? ($kind === 'certificate' ? 'certificate' : 'doc'));
                    $name = (string) ($doc['name'] ?? basename($path));

                    return [
                        'id' => $id,
                        'name' => $name,
                        'is_image' => str_starts_with($mime, 'image/'),
                        'is_pdf' => $mime === 'application/pdf' || Str::endsWith(Str::lower($name), '.pdf'),
                        'preview_url' => route('sales-support.documents.presets.file', [$preset, $kind, $id, 'preview' => 1]),
                        'download_url' => route('sales-support.documents.presets.file', [$preset, $kind, $id, 'download' => 1]),
                    ];
                };

                $cert = is_array($preset->secretary_certificate) ? $format($preset->secretary_certificate, 'certificate') : null;
                $ids = collect($preset->id_documents ?? [])
                    ->filter(static fn ($doc): bool => is_array($doc))
                    ->map(fn (array $doc): array => $format($doc, 'id'))
                    ->values()
                    ->all();

                return [
                    'id' => $preset->id,
                    'name' => $preset->name,
                    'designation' => (string) ($preset->designation ?? ''),
                    'is_default' => (bool) $preset->is_default,
                    'secretary_certificate' => $cert,
                    'id_documents' => $ids,
                ];
            })
            ->all();
    }

    /** @return list<array{path: string, name: string, uploaded_at: string}> */
    private function copyPresetFiles(int $presetId, string $item, int $userId, ?array $selectedFileIds = null): array
    {
        $expectedCategory = match ($item) {
            'authorized_signatory_ids' => LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE,
            'secretary_certificate', 'corporate_secretary_ids' => LtoPreset::CATEGORY_CORPORATE_SECRETARY,
            default => null,
        };
        if ($expectedCategory === null) {
            throw ValidationException::withMessages(['preset_id' => 'Presets cannot be applied to this requirement.']);
        }

        $preset = LtoPreset::query()->find($presetId);
        if (! $preset || $preset->category !== $expectedCategory) {
            throw ValidationException::withMessages(['preset_id' => 'Selected preset is invalid for this requirement.']);
        }

        $preset->ensureFixturesOnDisk();

        if ($item === 'secretary_certificate') {
            $sources = is_array($preset->secretary_certificate) ? [$preset->secretary_certificate] : [];
        } elseif ($item === 'corporate_secretary_ids' && is_array($selectedFileIds) && $selectedFileIds !== []) {
            $byId = collect();
            $candidates = LtoPreset::query()
                ->where('category', LtoPreset::CATEGORY_CORPORATE_SECRETARY)
                ->get();
            foreach ($candidates as $candidate) {
                $candidate->ensureFixturesOnDisk();
                foreach ($candidate->id_documents ?? [] as $doc) {
                    if (is_array($doc) && isset($doc['id'])) {
                        $byId->put((string) $doc['id'], $doc);
                    }
                }
            }
            $sources = collect($selectedFileIds)
                ->map(static fn ($id): ?array => $byId->get((string) $id))
                ->filter()
                ->values()
                ->all();
        } else {
            $sources = collect($preset->id_documents ?? [])
                ->filter(static fn ($doc): bool => is_array($doc))
                ->when(
                    is_array($selectedFileIds) && $selectedFileIds !== [],
                    static fn (Collection $docs): Collection => $docs->filter(
                        static fn (array $doc): bool => in_array((string) ($doc['id'] ?? ''), $selectedFileIds, true)
                    ),
                )
                ->values()
                ->all();
        }

        if ($sources === []) {
            throw ValidationException::withMessages([
                'preset_id' => $item === 'secretary_certificate'
                    ? "This Corporate Secretary preset does not have a Secretary's Certificate attached yet."
                    : 'This preset does not have any ID documents attached.',
            ]);
        }

        $disk = Storage::disk('local');
        $copied = [];
        try {
            foreach ($sources as $doc) {
                $sourcePath = (string) ($doc['path'] ?? '');
                if ($sourcePath === ''
                    || str_contains($sourcePath, '..')
                    || str_contains($sourcePath, '\\')
                    || ! Str::startsWith($sourcePath, 'sales-support/lto-presets/')
                    || ! $disk->fileExists($sourcePath)) {
                    throw ValidationException::withMessages(['preset_id' => 'One or more preset files are unavailable on storage.']);
                }

                $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
                if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                    throw ValidationException::withMessages(['preset_id' => 'Unsupported preset file format.']);
                }

                $destPath = "sales-support/lto/{$userId}/".Str::uuid().".{$ext}";
                if (! $disk->copy($sourcePath, $destPath)) {
                    abort(503, 'Upload storage is unavailable.');
                }

                $copied[] = [
                    'path' => $destPath,
                    'name' => Str::limit(basename(str_replace('\\', '/', (string) ($doc['name'] ?? basename($sourcePath)))), 180, ''),
                    'uploaded_at' => now()->toIso8601String(),
                ];
            }
        } catch (\Throwable $error) {
            if ($copied !== []) {
                $disk->delete(array_column($copied, 'path'));
            }
            throw $error;
        }

        return $copied;
    }

    private function reference(Request $request): string
    {
        $reference = $request->query('dealer', LtoDraftItem::REFERENCE);
        abort_unless(is_string($reference) && $reference !== '' && strlen($reference) <= 40, 404);
        $normalized = strtoupper($reference);
        abort_if(str_starts_with($normalized, LtoDraftItem::RENEWAL_PREFIX), 404);

        return $normalized;
    }

    private function drafts(Request $request): Builder
    {
        return LtoDraftItem::where('user_id', $request->user()->id);
    }

    private function sectionProgress(Collection $sections, Collection $savedKeys): array
    {
        return $sections->mapWithKeys(function (array $section) use ($savedKeys): array {
            $itemKeys = collect($section['items'])->pluck('key');
            $completed = $itemKeys->intersect($savedKeys)->count();

            return [
                $section['title'] => match (true) {
                    $completed === 0 => 'Not Started',
                    $completed === $itemKeys->count() => 'Completed',
                    default => 'In Progress',
                },
            ];
        })->all();
    }

    private function withBusinessPermitKeys(Collection $keys, ?Site $site): Collection
    {
        return $this->withPermitDocumentKeys($keys, collect($this->businessPermits->requirementsForSite($site)));
    }

    private function withPermitDocumentKeys(Collection $keys, Collection $documents): Collection
    {
        return $keys->diff($documents->pluck('key'))->concat($documents->where('completes_requirement', true)->pluck('key'));
    }

    private function businessPermitRequest(string $reference, Collection $savedKeys): array
    {
        $sectionUrl = route('sales-support.applications.create', ['dealer' => $reference]).'#section-business-permit';

        $ctcComplete = $savedKeys->contains('business_permit_ctc');
        $receiptComplete = $savedKeys->contains('business_permit_receipt');

        $documents = [
            [
                'label' => 'CTC Business Permit',
                'status' => $ctcComplete ? 'valid' : 'missing',
                'passes_gate' => $ctcComplete,
                'url' => $sectionUrl,
            ],
            [
                'label' => 'Business Permit Receipt',
                'status' => $receiptComplete ? 'valid' : 'missing',
                'passes_gate' => $receiptComplete,
                'url' => $sectionUrl,
            ],
        ];

        return [
            'documents' => $documents,
            'count' => collect($documents)->where('passes_gate', false)->count(),
        ];
    }

    private function eligibleDealers(Collection $started): Collection
    {
        return DealerApplication::with(['site.company', 'site.businessPermitApplications', 'bpFile', 'noaFile'])
            ->where('bp_status', 'approved')->whereNotNull('bp_file_id')
            ->whereNotIn('reference_code', $started)->get()
            ->filter(fn (DealerApplication $dealer) => $dealer->site && $dealer->canRequestCompanyDocuments());
    }

    private function ensureEligible(?DealerApplication $dealer): void
    {
        abort_unless($dealer?->site && $dealer->canRequestCompanyDocuments(),
            403, 'DND must upload and confirm the Notice of Award before Sales Support can start the LTO application.');
    }

    private function dndSignedFormFields(string $reference, ?DealerApplication $dealer): array
    {
        $dealership = $this->dealership($reference, $dealer);

        return array_filter([
            'business-name' => trim((string) ($dealership['legal_name'] ?? '')),
            'business-address' => trim((string) ($dealership['address'] ?? '')),
        ], static fn (string $value): bool => $value !== '');
    }

    public function printableForm(Request $request, LtoPrintableApplication $pdf): Response
    {
        $reference = $this->reference($request);
        $started = $this->drafts($request)->where('reference', $reference)->exists();
        $dealer = $reference === LtoDraftItem::REFERENCE ? null
            : DealerApplication::with('site.company')->where('reference_code', $reference)->first();
        if (! $started) {
            $this->ensureEligible($dealer);
        } elseif ($reference !== LtoDraftItem::REFERENCE) {
            abort_unless($dealer?->site?->isAvailableToPermits(), 403, 'The linked dealer is unavailable.');
        }

        if (is_array($request->input('fields'))) {
            $request->merge([
                'fields' => array_merge($request->input('fields'), $this->dndSignedFormFields($reference, $dealer)),
            ]);
        }

        $details = $request->validate(LtoDraftItem::fieldRules('signed-form', forPrint: true))['fields'];

        return response($pdf->generate($details), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="LTO-New-Application-'.Str::slug($reference).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function save(Request $request, string $item, LtoSignedFormReader $signedFormReader): JsonResponse
    {
        abort_if(in_array($item, ['business_permit_ctc', 'business_permit_receipt'], true), 403, 'Business Permit documents are managed by Permits & Licenses.');
        $isAccreditation = $item === LtoDraftItem::ACCREDITATION_KEY;
        $section = $isAccreditation
            ? 'lto-accreditation'
            : collect(LtoDraftItem::sections())->search(fn ($section) => collect($section['items'])->contains('key', $item));
        abort_if($section === false, 404);
        $reference = $this->reference($request);
        $dealerSite = DealerApplication::with('site')->where('reference_code', $reference)->first()?->site;
        abort_if($dealerSite?->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing the LTO application.');
        $draft = $this->drafts($request)->where('reference', $reference);
        if (! $draft->exists()) {
            $this->ensureEligible(DealerApplication::where('reference_code', $reference)->first());
        }
        $allowsUpload = LtoDraftItem::allowsUpload($item);
        $signedForm = $item === 'signed-form';
        $dealerForForm = null;
        if ($signedForm || $isAccreditation) {
            $dealerForForm = $reference === LtoDraftItem::REFERENCE ? null
                : DealerApplication::with(['site.company', 'site.businessPermitApplications'])->where('reference_code', $reference)->first();
        }
        if ($isAccreditation && ! (clone $draft)->where('item_key', LtoDraftItem::ACCREDITATION_KEY)->exists()) {
            $this->ensureChecklistReadyForAccreditation($draft, $dealerForForm?->site);
        }
        if ($signedForm && is_string($request->input('fields'))) {
            $request->merge(['fields' => json_decode($request->input('fields'), true)]);
        }
        if ($signedForm && is_array($request->input('fields'))) {
            $request->merge([
                'fields' => array_merge($request->input('fields'), $this->dndSignedFormFields($reference, $dealerForForm)),
            ]);
        }
        $signedRemove = $signedForm && $request->has('remove_indices');
        $signedUpload = $signedForm && ! $signedRemove && ($request->has('attachments') || $request->missing('fields'));
        $fieldRules = $signedForm && ($request->missing('fields') || $signedRemove) ? [] : LtoDraftItem::fieldRules($item);
        $allowsPreset = in_array($item, ['authorized_signatory_ids', 'secretary_certificate', 'corporate_secretary_ids'], true);
        $appendShowroom = $item === 'showroom' && $request->boolean('append_attachments');
        $maxAttachments = match (true) {
            $item === 'showroom' => 20,
            in_array($item, ['authorized_signatory_ids', 'corporate_secretary_ids'], true) => 10,
            default => 1,
        };
        $rules = [
            'version' => 'required|integer|min:0',
            'append_attachments' => ['sometimes', 'boolean'],
            'preset_id' => $allowsPreset
                ? ['sometimes', 'prohibits:attachments,remove_indices', 'integer', 'min:1']
                : ['prohibited'],
            'preset_file_ids' => $allowsPreset
                ? ['sometimes', 'array', 'min:1', 'max:'.$maxAttachments]
                : ['prohibited'],
            'preset_file_ids.*' => ['required', 'string', 'max:80'],
            'attachments' => $allowsUpload
                ? [$signedUpload ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:'.$maxAttachments]
                : ['prohibited'],
            'attachments.*' => ['required', 'file', 'max:10240', $section === 'photos' ? 'mimes:jpg,jpeg,png' : 'mimes:pdf,jpg,jpeg,png'],
            'remove_indices' => $allowsUpload
                ? array_values(array_filter(['sometimes', $appendShowroom ? null : 'prohibits:attachments', 'array', 'list', 'min:1', $signedForm ? 'max:1' : 'max:20']))
                : ['prohibited'],
            'remove_indices.*' => ['required', 'integer', 'distinct', 'min:0'],
            ...$fieldRules,
        ];
        if ($signedUpload) {
            $rules['signed_and_notarized'] = 'accepted';
            $rules['manual_override'] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($rules, [
            'signed_and_notarized.accepted' => 'Confirm that the document is signed and notarized.',
        ]);
        if ($signedForm && isset($data['fields'])) {
            $data['fields'] = LtoDraftItem::capitalizeFormFields($data['fields']);
        }

        $scanResult = null;
        $manualOverride = false;
        if ($signedUpload) {
            $dndFields = $this->dndSignedFormFields($reference, $dealerForForm);
            $uploadedFile = $request->file('attachments')[0];
            $scanResult = $signedFormReader->read($uploadedFile, $dndFields);
            $manualOverride = (bool) ($data['manual_override'] ?? false);

            if (! $scanResult['matched'] && ! $manualOverride) {
                return response()->json([
                    'mismatch' => true,
                    'message' => 'Uploaded document did not match the expected application form fields.',
                    'mismatches' => $scanResult['mismatches'],
                    'extracted_fields' => $scanResult['fields'],
                ], 422);
            }

            if ($scanResult['matched']) {
                $data['fields'] = LtoDraftItem::capitalizeFormFields(array_merge($scanResult['fields'], $dndFields));
            } else {
                $merged = array_merge($data['fields'] ?? [], $scanResult['fields']);
                if ($merged !== []) {
                    $data['fields'] = LtoDraftItem::capitalizeFormFields(array_merge($merged, $dndFields));
                }
            }
        }

        $disk = Storage::disk('local');
        $uploaded = [];
        $replaced = [];
        try {
            if (isset($data['preset_id'])) {
                $uploaded = $this->copyPresetFiles((int) $data['preset_id'], $item, $request->user()->id, $data['preset_file_ids'] ?? null);
            } else {
                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store('sales-support/lto/'.$request->user()->id, 'local');
                    abort_unless($path, 503, 'Upload storage is unavailable.');
                    $uploaded[] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'uploaded_at' => now()->toIso8601String()];
                }
            }
            if (DB::transactionLevel() > 0) {
                DB::afterRollBack(fn () => $disk->delete(array_column($uploaded, 'path')));
            }
            $row = DB::transaction(function () use ($request, $reference, $draft, $item, $allowsUpload, $signedForm, $isAccreditation, $manualOverride, $data, $uploaded, $dealerSite, $appendShowroom, $maxAttachments, &$replaced) {
                $lockedSite = $dealerSite ? Site::query()->lockForUpdate()->findOrFail($dealerSite->id) : null;
                abort_if($lockedSite?->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing the LTO application.');
                $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                // Existing dealer-linked drafts also need to serialize writes with dealer deletion.
                $dealer = $reference === LtoDraftItem::REFERENCE ? null
                    : DealerApplication::where('reference_code', $reference)->lockForUpdate()->first();
                abort_if(($lockedSite && $dealer?->site_id !== $lockedSite->id) || ($dealer && ! $lockedSite), 409, 'The linked dealer changed. Reload the application.');
                if (! $draft->exists()) {
                    $this->ensureEligible($dealer);
                } elseif ($reference !== LtoDraftItem::REFERENCE) {
                    abort_unless($dealer?->site?->isAvailableToPermits(), 403, 'The linked dealer is unavailable.');
                }
                $row = (clone $draft)->firstOrNew(['item_key' => $item]);
                $site = $isAccreditation && $dealer?->site_id ? ($lockedSite ?? Site::lockForUpdate()->findOrFail($dealer->site_id)) : null;
                if ($isAccreditation && ! $row->exists) {
                    $this->ensureChecklistReadyForAccreditation($draft, $site, lock: true);
                }
                abort_if((int) $row->version !== (int) $data['version'], 409, 'This item changed. Reload to see the saved version.');
                $existing = $row->files ?? [];
                $indices = $data['remove_indices'] ?? [];
                if (array_diff($indices, array_keys($existing))) {
                    throw ValidationException::withMessages(['remove_indices' => 'The selected attachment is unavailable. Reload the checklist.']);
                }
                if ($allowsUpload && ! $uploaded && ! $indices && ! $row->hasRequiredEvidence()) {
                    throw ValidationException::withMessages(['attachments' => 'Choose a file before saving.']);
                }
                if ($appendShowroom) {
                    $replaced = array_intersect_key($existing, array_flip($indices));
                    $kept = array_values(array_diff_key($existing, $replaced));
                    if (count($kept) + count($uploaded) > $maxAttachments) {
                        throw ValidationException::withMessages(['attachments' => "Upload at most {$maxAttachments} showroom photos."]);
                    }
                    $files = array_merge($kept, $uploaded);
                } else {
                    $replaced = $uploaded ? $existing : array_intersect_key($existing, array_flip($indices));
                    $files = $uploaded ?: array_values(array_diff_key($existing, $replaced));
                }
                $fields = $signedForm && $files === [] ? [] : ($data['fields'] ?? $row->fields ?? []);
                if ($item === 'confirmation') {
                    $fields += Arr::only($row->fields ?? [], ['created-date']);
                }
                if ($isAccreditation && $replaced !== []) {
                    $previous = array_values($replaced)[0];
                    $row->document_history = [
                        ['name' => $previous['name'], 'validity_date' => $row->fields['validity-date'] ?? null],
                        ...($row->document_history ?? []),
                    ];
                }
                $row->fill([
                    'user_id' => $request->user()->id, 'reference' => $reference,
                    'fields' => $fields, 'files' => $files,
                    'version' => (int) $row->version + 1,
                ])->save();
                if ($site) {
                    $effective = LtoAccreditation::where('site_id', $site->id)->lockForUpdate()->first();
                    if ($effective && ! $effective->completed_renewal_cycle && $files === []) {
                        throw ValidationException::withMessages(['remove_indices' => 'Replace the current accreditation certificate before removing it.']);
                    }
                    if (! $effective?->completed_renewal_cycle && $files !== [] && ! empty($fields['validity-date'])) {
                        ($effective ?? new LtoAccreditation(['site_id' => $site->id]))->fill([
                            'accreditation_number' => $fields['accreditation-number'] ?? null,
                            'expires_on' => $fields['validity-date'],
                        ])->save();
                    }
                }
                app(AuditLogger::class)->record(
                    action: 'lto_item_saved',
                    module: AuditLog::MODULE_SALES_SUPPORT,
                    description: "Saved LTO application requirement ({$item}).",
                    subject: $row,
                    newValues: [
                        'item' => $item, 'version' => $row->version,
                        ...(isset($data['preset_id']) ? ['preset_id' => (int) $data['preset_id']] : []),
                        ...($indices ? ['removed_attachments' => count($indices)] : []),
                        ...(isset($data['signed_and_notarized']) ? ['signed_and_notarized' => true] : []),
                        ...($manualOverride ? ['manual_override' => true] : []),
                    ],
                    request: $request,
                );

                return $row;
            });
        } catch (\Throwable $error) {
            $disk->delete(array_column($uploaded, 'path'));
            throw $error;
        }
        DB::afterCommit(fn () => $disk->delete(array_column($replaced, 'path')));

        $payload = $row->presentation();
        if ($signedUpload && $scanResult !== null) {
            $payload['matched'] = $scanResult['matched'];
            $payload['manual_override'] = $manualOverride;
            $payload['message'] = $scanResult['matched']
                ? 'Signed and notarized form verified and fields filled from the document.'
                : 'Signed and notarized form approved and uploaded after manual check.';
        }

        return response()->json($payload);
    }

    public function file(Request $request, string $item, int $index): StreamedResponse
    {
        $reference = $this->reference($request);
        $dealer = DealerApplication::where('reference_code', $reference)->first();
        abort_if($dealer && ! $dealer->site?->isAvailableToPermits(), 404);
        $row = $this->drafts($request)->where('reference', $reference)->where('item_key', $item)->firstOrFail();
        $file = $row->files[$index] ?? null;
        abort_unless($file && $request->integer('version') === $row->version, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->fileExists($file['path']), 404);

        return $disk->response($file['path'], $file['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('preview') ? 'inline' : 'attachment');
    }

    public function renewals(Request $request): View
    {
        $today = today(config('compliance.sla.timezone'));
        $todayString = $today->toDateString();
        $afterNoticeWindow = $today->copy()->addDays(LtoAccreditation::RENEWAL_NOTICE_DAYS + 1)->toDateString();
        $companies = Company::query()->orderBy('legal_name')->pluck('legal_name', 'id')
            ->mapWithKeys(fn (string $name, int|string $id) => [(string) $id => $name])
            ->all();
        $search = $request->query('search');
        $company = $request->query('company');
        $dealer = $request->query('dealer');
        $status = $request->query('status');
        $progress = $request->query('progress');
        $dealers = Site::query()->whereIn('id', LtoAccreditation::query()->select('site_id'))
            ->orderBy('operating_name')->orderBy('reference_code')->pluck('operating_name', 'reference_code')->all();
        $filters = [
            'search' => is_string($search) ? trim($search) : '',
            'company' => is_string($company) && isset($companies[$company]) ? $company : '',
            'dealer' => is_string($dealer) && isset($dealers[$dealer]) ? $dealer : '',
            'status' => is_string($status) && isset(self::RENEWAL_STATUSES[$status]) ? $status : '',
            'progress' => is_string($progress) && isset(self::WORKFLOW_PROGRESS[$progress]) ? $progress : '',
        ];
        $sort = TableSort::resolve($request, ['reference', 'dealer_status', 'dealer', 'number', 'expiry', 'status', 'progress']);
        $total = LtoAccreditation::whereHas('site')->count();
        $accreditations = LtoAccreditation::with('site.company')->whereHas('site', function (Builder $sites) use ($filters) {
            if ($filters['search'] !== '') {
                DirectorySearch::contains($sites->getQuery(), [
                    'sites.operating_name', 'sites.reference_code',
                    '(SELECT legal_name FROM companies WHERE companies.id = sites.company_id)',
                    'lto_accreditations.accreditation_number',
                ], $filters['search']);
            }
        })
            ->when($filters['company'] !== '', fn ($query) => $query->whereHas('site', fn ($siteQuery) => $siteQuery->where('company_id', $filters['company'])))
            ->when($filters['dealer'] !== '', fn ($query) => $query->whereHas('site', fn ($siteQuery) => $siteQuery->where('reference_code', $filters['dealer'])))
            ->when($filters['status'] === 'expired', fn ($query) => $query->where('expires_on', '<', $todayString))
            ->when($filters['status'] === 'expiring', fn ($query) => $query->where('expires_on', '>=', $todayString)->where('expires_on', '<', $afterNoticeWindow))
            ->when($filters['status'] === 'active', fn ($query) => $query->where('expires_on', '>=', $afterNoticeWindow))
            ->orderBy('expires_on')->orderBy('id');
        if ($sort['column'] !== '') {
            $matching = $this->renewalProgress($this->renewalEntries($request, $accreditations->get()));
            if ($filters['progress'] !== '') {
                $matching = $matching->where('workflow_progress', $filters['progress']);
            }
            $matching = TableSort::apply($matching, $sort, [
                'reference' => fn ($row) => $row['reference_code'],
                'dealer_status' => fn ($row) => $row['site']->isDealerClosed() ? 'Closed' : 'Active',
                'dealer' => fn ($row) => $row['operating_name'],
                'number' => fn ($row) => $row['accreditation_number'],
                'expiry' => fn ($row) => $row['expires_on']?->getTimestamp(),
                'status' => fn ($row) => ['expired' => 0, 'expiring' => 1, 'active' => 2][$row['status']],
                'progress' => fn ($row) => count(array_filter($row['progress'], fn ($state) => $state === 'Completed')),
            ], fn ($row) => $row['reference_code']);
            $pagination = WorkflowPagination::fromRows($request, $matching, $filters + TableSort::query($sort));
            $visible = $pagination->getCollection();
        } elseif ($filters['progress'] !== '') {
            $matching = $this->renewalProgress($this->renewalEntries($request, $accreditations->get()), completionOnly: true)
                ->where('workflow_progress', $filters['progress']);
            $pagination = WorkflowPagination::fromRows($request, $matching, $filters);
            $visible = $pagination->getCollection();
        } else {
            $pagination = WorkflowPagination::fromQuery($accreditations, $filters);
            $visible = $this->renewalEntries($request, new ModelCollection($pagination->items()));
        }

        return view('sales-support.renewals.index', [
            'pageTitle' => 'LTO Renewal',
            'rows' => $this->renewalProgress($visible),
            'pagination' => $pagination,
            'total' => $total,
            'companies' => $companies,
            'dealers' => $dealers,
            'statuses' => self::RENEWAL_STATUSES,
            'progressOptions' => self::WORKFLOW_PROGRESS,
            'filters' => $filters,
            'sort' => $sort,
        ]);
    }

    private function renewalEntries(Request $request, ModelCollection $accreditations): Collection
    {
        if ($accreditations->isEmpty()) {
            return collect();
        }

        $today = today(config('compliance.sla.timezone'));
        $todayString = $today->toDateString();
        $afterNoticeWindow = $today->copy()->addDays(LtoAccreditation::RENEWAL_NOTICE_DAYS + 1)->toDateString();
        $references = $accreditations->mapWithKeys(fn (LtoAccreditation $record) => [
            $record->id => LtoDraftItem::renewalReference($record->site->reference_code),
        ]);
        $renewalDrafts = $this->drafts($request)
            ->whereIn('reference', $references)
            ->get(['reference', 'renewal_cycle', 'item_key', 'files', 'updated_at'])->toBase()
            ->groupBy(['reference', 'renewal_cycle']);
        $accreditations->loadMissing(['inventoryTasks:id,lto_accreditation_id,renewal_cycle,requested_at,completed_at,signed_path,updated_at']);

        return $accreditations->toBase()->map(function (LtoAccreditation $accreditation) use ($todayString, $afterNoticeWindow, $references, $renewalDrafts) {
            $rowStatus = match (true) {
                $accreditation->expires_on->toDateString() < $todayString => 'expired',
                $accreditation->expires_on->toDateString() < $afterNoticeWindow => 'expiring',
                default => 'active',
            };
            $draftCycles = $renewalDrafts->get($references[$accreditation->id], collect());
            $tasks = $accreditation->inventoryTasks->keyBy('renewal_cycle');
            $nextCycle = $accreditation->nextRenewalCycle();
            $cycle = $accreditation->defaultRenewalCycle($draftCycles->has($nextCycle) || $tasks->has($nextCycle));
            $saved = $draftCycles->get($cycle, collect());
            $inventoryTask = $tasks->get($cycle);

            return [
                'id' => $accreditation->id,
                'updated_at' => max($saved->max('updated_at') ?? $accreditation->updated_at, $inventoryTask?->updated_at)->timezone('Asia/Manila'),
                'reference_code' => $accreditation->site->reference_code,
                'operating_name' => $accreditation->site->operating_name,
                'legal_name' => $accreditation->site->company?->legal_name,
                'accreditation_number' => $accreditation->accreditation_number,
                'expires_on' => $accreditation->expires_on,
                'status' => $rowStatus,
                'has_draft' => $saved->isNotEmpty() || $inventoryTask !== null,
                'issued_cycle' => $cycle <= $accreditation->completed_renewal_cycle,
                'site' => $accreditation->site,
                'saved' => $saved,
                'inventory_task' => $inventoryTask,
            ];
        });
    }

    private function renewalProgress(Collection $entries, bool $completionOnly = false): Collection
    {
        $sections = collect(LtoDraftItem::renewalSections());
        $needsProgress = fn (array $entry) => ! isset($entry['progress'])
            && ! $entry['issued_cycle'] && (! $completionOnly || $entry['saved']->contains('item_key', LtoDraftItem::ACCREDITATION_KEY));
        $sites = $entries->filter($needsProgress)->pluck('site')->all();
        (new ModelCollection($sites))->loadMissing('businessPermitApplications');

        return $entries->map(function (array $entry) use ($needsProgress, $sections): array {
            if ($entry['issued_cycle']) {
                $entry['progress'] = $sections->pluck('title')->mapWithKeys(fn (string $title) => [$title => 'Completed'])
                    ->put('LTO Accreditation', 'Completed')->all();
                $entry['workflow_progress'] = 'completed';

                return $entry;
            }
            if (! $needsProgress($entry)) {
                return $entry + ['workflow_progress' => 'pending'];
            }

            $savedKeys = $entry['saved']->filter->hasRequiredEvidence()->pluck('item_key');
            if ($entry['inventory_task']?->hasSignedFile()) {
                $savedKeys->push('unsold_units');
            }
            $progress = $this->sectionProgress($sections, $this->withBusinessPermitKeys($savedKeys, $entry['site']));
            $progress['LTO Accreditation'] = match (true) {
                array_diff($progress, ['Completed']) !== [] => 'Locked',
                $savedKeys->contains(LtoDraftItem::ACCREDITATION_KEY) => 'Completed',
                default => 'Not Started',
            };
            $entry['workflow_progress'] = $progress['LTO Accreditation'] === 'Completed' ? 'completed' : 'pending';
            $entry['progress'] = $progress;

            return $entry;
        });
    }

    public function storeAccreditation(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'site_id' => ['required', 'integer'],
            'accreditation_number' => ['nullable', 'string', 'max:120'],
            'expires_on' => ['required', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($data, $request, $audit) {
            $site = Site::lockForUpdate()->find($data['site_id']);
            if (! $site) {
                throw ValidationException::withMessages(['site_id' => 'Select an available dealership.']);
            }
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before recording LTO accreditation.');
            if (LtoAccreditation::where('site_id', $site->id)->exists()) {
                throw ValidationException::withMessages(['site_id' => 'An accreditation is already recorded for this dealership.']);
            }

            $accreditation = LtoAccreditation::create($data);
            $audit->record(
                action: 'lto_accreditation_recorded',
                module: AuditLog::MODULE_SALES_SUPPORT,
                description: "Recorded prior LTO accreditation for {$site->reference_code}.",
                subject: $accreditation,
                newValues: $data,
                request: $request,
            );
        }, 3);

        return redirect()->route('sales-support.renewals.index')->with('success', 'Accreditation recorded.');
    }

    public function showRenewal(Request $request, LtoAccreditation $accreditation): View
    {
        $accreditation->load(['site.company', 'inventoryTasks']);
        abort_unless($accreditation->site, 404);
        $reference = LtoDraftItem::renewalReference($accreditation->site->reference_code);
        $draftCycles = $this->drafts($request)->where('reference', $reference)->get()->groupBy('renewal_cycle');
        $tasks = $accreditation->inventoryTasks->keyBy('renewal_cycle');
        $nextCycle = $accreditation->nextRenewalCycle();
        $nextStarted = $draftCycles->has($nextCycle) || $tasks->has($nextCycle);
        $defaultCycle = $accreditation->defaultRenewalCycle($nextStarted);
        $cycle = $this->renewalCycle($request, $accreditation, $defaultCycle);
        $saved = $draftCycles->get($cycle, collect());
        $completedCertificate = $saved->firstWhere('item_key', LtoDraftItem::ACCREDITATION_KEY);
        $historical = $cycle < $defaultCycle;
        $completedRenewal = $cycle <= $accreditation->completed_renewal_cycle;

        $businessPermitDocuments = $completedRenewal ? [] : $this->businessPermits->forSite($accreditation->site);
        $savedPresentation = $this->mergeBusinessPermitSaved(
            $saved->mapWithKeys(fn (LtoDraftItem $row) => [$row->item_key => $this->renewalPresentation($accreditation, $row)]),
            $businessPermitDocuments,
        );
        $inventoryTask = $tasks->get($cycle);
        if ($inventoryTask?->hasSignedFile()) {
            $savedPresentation->put('unsold_units', [
                'version' => $inventoryTask->version,
                'fields' => [],
                'files' => [['name' => $inventoryTask->signed_name, 'url' => route('sales-support.renewals.inventory-file', [
                    'accreditation' => $accreditation, ...($cycle > 1 ? ['cycle' => $cycle] : []),
                ])]],
            ]);
        }

        return view('sales-support.renewals.show', [
            'pageTitle' => 'LTO Renewal Checklist',
            'accreditation' => $accreditation,
            'renewalOverview' => $this->renewalOverview($completedCertificate?->fields['validity-date']
                ? Carbon::parse($completedCertificate->fields['validity-date']) : $accreditation->expires_on),
            'renewalCycle' => $cycle,
            'nextRenewalCycle' => $nextCycle,
            'completedRenewal' => $completedRenewal,
            'canCorrectRenewal' => $completedRenewal && ! $historical && $completedCertificate !== null
                && ! $accreditation->isDueForRenewal() && ! $nextStarted
                && ! LtoDraftItem::where('reference', $reference)->where('renewal_cycle', $nextCycle)->exists(),
            'historicalRenewal' => $historical,
            'renewalHistory' => $draftCycles->keys()->merge($tasks->keys())->unique()
                ->filter(fn (int $savedCycle) => $savedCycle <= $accreditation->completed_renewal_cycle && $savedCycle !== $cycle)
                ->sortDesc(),
            'permitEvidence' => $this->renewalPermitEvidence($accreditation, $cycle, $completedCertificate),
            'sections' => LtoDraftItem::renewalSections(),
            'fields' => LtoDraftItem::FIELDS,
            'saved' => $savedPresentation,
            'businessPermitDocuments' => $businessPermitDocuments,
            'businessPermitValidity' => $completedRenewal ? null : $this->businessPermits->validityForSite($accreditation->site),
            'inventoryTask' => $inventoryTask,
            'dealership' => $this->renewalDealership($accreditation),
            'directoryRepresentativePresets' => $this->directoryRepresentativePresets(),
            'directorySecretaryPresets' => $this->directorySecretaryPresets(),
        ]);
    }

    public function notifyInventory(Request $request, LtoAccreditation $accreditation, AuditLogger $audit): RedirectResponse
    {
        abort_if($accreditation->site?->isDealerClosed(), 403, 'This dealer is closed. Reopen it before requesting inventory documents.');
        $cycle = $this->renewalCycle($request, $accreditation);
        DB::transaction(function () use ($request, $accreditation, $cycle, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($accreditation->site_id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before requesting inventory documents.');
            $locked = LtoAccreditation::whereKey($accreditation->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->site, 404);
            abort_unless($cycle === $locked->nextRenewalCycle(), 409, 'This renewal cycle has closed. Open the current checklist.');
            $task = $locked->inventoryTask($cycle)->firstOrNew(['renewal_cycle' => $cycle]);
            if ($task->requested_at || $task->hasSignedFile()) {
                return;
            }
            $task->fill(['requested_by' => $request->user()->id, 'requested_at' => now()])->save();
            User::where('system_role', User::ROLE_INVENTORY)->where('account_status', User::STATUS_ACTIVE)
                ->eachById(fn (User $user) => $user->notify(new LtoInventoryNotification($locked, $cycle, completed: false)));
            $audit->record('lto_inventory_requested', AuditLog::MODULE_SALES_SUPPORT, 'Requested the unsold-unit document.', $task);
        });

        return redirect(route('sales-support.renewals.show', ['accreditation' => $accreditation, 'cycle' => $cycle]).'#section-unsold-units')
            ->with('success', 'Inventory has been notified.');
    }

    public function inventoryFile(Request $request, LtoAccreditation $accreditation): StreamedResponse
    {
        abort_unless($accreditation->site, 404);

        $cycle = $this->renewalCycle($request, $accreditation);

        $response = $accreditation->inventoryTask($cycle)->firstOrFail()->signedResponse($request->boolean('preview'));
        if ($request->isMethod('GET')) {
            $request->user()->unreadNotifications()->where('type', LtoInventoryNotification::class)
                ->where('data->site_id', $accreditation->site_id)->where('data->renewal_cycle', $cycle)
                ->where('data->request_response', true)->update(['read_at' => now()]);
        }

        return $response;
    }

    public function printableRenewalForm(Request $request, LtoAccreditation $accreditation, LtoPrintableApplication $pdf): Response
    {
        $accreditation->load('site.company');
        abort_unless($accreditation->site, 404);
        $cycle = $this->renewalCycle($request, $accreditation);
        $fields = $request->input('fields');
        if (is_array($fields)) {
            $savedForm = $this->drafts($request)
                ->where('reference', LtoDraftItem::renewalReference($accreditation->site->reference_code))
                ->where('renewal_cycle', $cycle)
                ->where('item_key', 'renewal-signed-form')
                ->first();
            $request->merge([
                'fields' => array_merge(
                    ['date' => $savedForm?->fields['date'] ?? today(config('compliance.sla.timezone'))->toDateString()],
                    $fields,
                    $this->renewalLockedFields($accreditation, $savedForm?->fields['prior-expiry-date'] ?? null),
                ),
            ]);
        }
        $details = $request->validate(LtoDraftItem::fieldRules('renewal-signed-form', forPrint: true))['fields'];

        return response($pdf->generateRenewal($details), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="LTO-Renewal-'.Str::slug($accreditation->site->reference_code).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function saveRenewalItem(Request $request, LtoAccreditation $accreditation, string $item, LtoSignedFormReader $signedFormReader): JsonResponse
    {
        abort_if(in_array($item, ['business_permit_ctc', 'business_permit_receipt'], true), 403, 'Business Permit documents are managed by Permits & Licenses.');
        abort_if($item === 'unsold_units', 403, 'Unsold-unit documents are managed by Inventory.');
        $isAccreditation = $item === LtoDraftItem::ACCREDITATION_KEY;
        abort_unless($isAccreditation || collect(LtoDraftItem::renewalSections())
            ->contains(fn ($section) => collect($section['items'])->contains('key', $item)), 404);
        $accreditation->load('site.company');
        abort_unless($accreditation->site, 404);
        abort_if($accreditation->site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing the LTO renewal.');

        $reference = LtoDraftItem::renewalReference($accreditation->site->reference_code);
        $cycle = $this->renewalCycle($request, $accreditation);
        $draft = $this->drafts($request)->where('reference', $reference)->where('renewal_cycle', $cycle);

        $signedForm = $item === 'renewal-signed-form';
        if ($signedForm && is_string($request->input('fields'))) {
            $request->merge(['fields' => json_decode($request->input('fields'), true)]);
        }
        if ($signedForm && is_array($request->input('fields'))) {
            $request->merge([
                'fields' => array_merge($request->input('fields'), $this->renewalLockedFields($accreditation)),
            ]);
        }

        $signedRemove = $signedForm && $request->has('remove_indices');
        $signedUpload = $signedForm && ! $signedRemove && ($request->has('attachments') || $request->missing('fields'));
        $fieldRules = match (true) {
            $isAccreditation => ['fields' => 'required|array:validity-date', 'fields.validity-date' => 'required|date_format:Y-m-d'],
            $signedForm && ($request->missing('fields') || $signedRemove) => [],
            $signedForm => ['fields.date' => 'sometimes|required|date_format:Y-m-d'] + LtoDraftItem::fieldRules($item),
            default => LtoDraftItem::fieldRules($item),
        };
        if ($signedUpload) {
            foreach ($fieldRules as $name => $rule) {
                if (str_starts_with($name, 'fields.') && ! str_starts_with($rule, 'sometimes|')) {
                    $fieldRules[$name] = 'sometimes|'.preg_replace('/^required\|/', 'nullable|', $rule);
                }
            }
        }
        $allowsPreset = in_array($item, ['authorized_signatory_ids', 'secretary_certificate', 'corporate_secretary_ids'], true);
        $maxRenewalFiles = in_array($item, ['authorized_signatory_ids', 'corporate_secretary_ids'], true) ? 10 : 1;
        $rules = [
            'version' => 'required|integer|min:0',
            'preset_id' => $allowsPreset
                ? ['sometimes', 'prohibits:attachments,remove_indices', 'integer', 'min:1']
                : ['prohibited'],
            'preset_file_ids' => $allowsPreset
                ? ['sometimes', 'array', 'min:1', 'max:'.$maxRenewalFiles]
                : ['prohibited'],
            'preset_file_ids.*' => ['required', 'string', 'max:80'],
            'attachments' => [$signedUpload ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:'.$maxRenewalFiles],
            'attachments.*' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
            'remove_indices' => ! $isAccreditation
                ? ['sometimes', 'prohibits:attachments', 'array', 'list', 'min:1', $signedForm ? 'max:1' : 'max:'.$maxRenewalFiles]
                : ['prohibited'],
            'remove_indices.*' => ['required', 'integer', 'distinct', 'min:0'],
            ...$fieldRules,
        ];
        if ($signedUpload) {
            $rules['signed_and_notarized'] = 'accepted';
            $rules['manual_override'] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($rules, [
            'signed_and_notarized.accepted' => 'Confirm that the document is signed and notarized.',
        ]);
        if ($signedForm && isset($data['fields'])) {
            $data['fields'] = LtoDraftItem::capitalizeFormFields($data['fields']);
        }

        $scanResult = null;
        $manualOverride = false;
        if ($signedUpload) {
            $lockedFields = $this->renewalLockedFields($accreditation);
            $scanResult = $signedFormReader->read($request->file('attachments')[0], $lockedFields, isRenewal: true);
            $manualOverride = ! $scanResult['matched'] && (bool) ($data['manual_override'] ?? false);

            if (! $scanResult['matched'] && ! $manualOverride) {
                return response()->json([
                    'mismatch' => true,
                    'message' => 'Uploaded document did not match the expected renewal form fields.',
                    'mismatches' => $scanResult['mismatches'],
                    'extracted_fields' => $scanResult['fields'],
                ], 422);
            }

            $data['fields'] = LtoDraftItem::capitalizeFormFields(array_replace(
                $data['fields'] ?? [],
                $scanResult['fields'],
                $lockedFields,
            ));
        }

        $disk = Storage::disk('local');
        $uploaded = [];
        $replaced = [];
        $archived = [];
        try {
            if (isset($data['preset_id'])) {
                $uploaded = $this->copyPresetFiles((int) $data['preset_id'], $item, $request->user()->id, $data['preset_file_ids'] ?? null);
            } else {
                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store('sales-support/lto/'.$request->user()->id, 'local');
                    abort_unless($path, 503, 'Upload storage is unavailable.');
                    $uploaded[] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'uploaded_at' => now()->toIso8601String()];
                }
            }
            if (DB::transactionLevel() > 0) {
                DB::afterRollBack(function () use ($disk, $uploaded, &$archived): void {
                    $disk->delete([...array_column($uploaded, 'path'), ...$archived]);
                });
            }
            $row = DB::transaction(function () use ($request, $accreditation, $reference, $cycle, $draft, $item, $isAccreditation, $signedForm, $manualOverride, $data, $disk, $uploaded, &$replaced, &$archived) {
                $site = Site::query()->lockForUpdate()->findOrFail($accreditation->site_id);
                abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing the LTO renewal.');
                $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $lockedAccreditation = LtoAccreditation::whereKey($accreditation->id)->lockForUpdate()->first();
                abort_unless($lockedAccreditation && $lockedAccreditation->site, 404);
                $row = (clone $draft)->firstOrNew(['item_key' => $item]);
                $nextCycle = $lockedAccreditation->nextRenewalCycle();
                $correcting = $cycle === $lockedAccreditation->completed_renewal_cycle && $isAccreditation && $row->exists
                    && ! $lockedAccreditation->isDueForRenewal()
                    && ! $lockedAccreditation->inventoryTask($nextCycle)->exists()
                    && ! LtoDraftItem::where('reference', $reference)->where('renewal_cycle', $nextCycle)->exists();
                abort_unless($cycle === $nextCycle || $correcting, 409, 'This renewal cycle has closed. Open the current checklist.');
                abort_if($lockedAccreditation->expires_on->toDateString() !== $accreditation->expires_on->toDateString(), 409, 'The recorded accreditation has changed. Reload the checklist.');
                abort_if((int) $row->version !== (int) $data['version'], 409, 'This item changed. Reload to see the saved version.');
                $existing = $row->files ?? [];
                $indices = $data['remove_indices'] ?? [];
                if (array_diff($indices, array_keys($existing))) {
                    throw ValidationException::withMessages(['remove_indices' => 'The selected attachment is unavailable. Reload the checklist.']);
                }
                if (! $uploaded && ! $indices && ! $row->hasRequiredEvidence()) {
                    throw ValidationException::withMessages(['attachments' => 'Choose a file before saving.']);
                }
                $replaced = $uploaded ? $existing : array_intersect_key($existing, array_flip($indices));
                $files = $uploaded ?: array_values(array_diff_key($existing, $replaced));
                $fields = $signedForm && $files === [] ? [] : ($data['fields'] ?? $row->fields ?? []);
                if ($signedForm && $files !== []) {
                    $fields += $row->fields ?? [];
                    $fields['date'] ??= $row->fields['date'] ?? today(config('compliance.sla.timezone'))->toDateString();
                }
                if ($isAccreditation) {
                    $documents = $correcting ? [] : $this->ensureRenewalReadyForAccreditation($draft, $lockedAccreditation, $cycle);
                    $certificatePath = $files[0]['path'] ?? null;
                    if (! $certificatePath || ! $disk->fileExists($certificatePath)) {
                        throw ValidationException::withMessages(['attachments' => 'Upload the renewed certificate before saving the expiry.']);
                    }
                    $currentExpiry = $lockedAccreditation->expires_on->toDateString();
                    $savedValidity = $row->fields['validity-date'] ?? null;
                    abort_if($savedValidity !== null && $savedValidity !== $currentExpiry, 409, 'The recorded accreditation has changed since this certificate was saved.');
                    $fields += [
                        'accreditation-number' => $lockedAccreditation->accreditation_number,
                        'prior-expiry-date' => $row->fields['prior-expiry-date'] ?? $currentExpiry,
                    ];
                    if ($fields['validity-date'] <= $fields['prior-expiry-date']) {
                        throw ValidationException::withMessages(['fields.validity-date' => 'The renewed expiry must follow the prior expiry.']);
                    }
                    if (! $correcting) {
                        $row->permit_evidence = $this->businessPermits->snapshot($lockedAccreditation, $cycle, $documents, $archived);
                    }
                    $lockedAccreditation->update(['expires_on' => $fields['validity-date'], 'completed_renewal_cycle' => $cycle]);
                    app(AuditLogger::class)->record(
                        action: 'lto_accreditation_renewed',
                        module: AuditLog::MODULE_SALES_SUPPORT,
                        description: "Saved LTO accreditation renewal for {$lockedAccreditation->site->reference_code}.",
                        subject: $lockedAccreditation,
                        oldValues: ['expires_on' => $currentExpiry],
                        newValues: ['expires_on' => $fields['validity-date'], 'renewal_cycle' => $cycle],
                        request: $request,
                    );
                }
                $row->fill([
                    'user_id' => $request->user()->id,
                    'reference' => $reference,
                    'renewal_cycle' => $cycle,
                    'fields' => $fields,
                    'files' => $files,
                    'version' => (int) $row->version + 1,
                ])->save();
                app(AuditLogger::class)->record(
                    action: 'lto_item_saved',
                    module: AuditLog::MODULE_SALES_SUPPORT,
                    description: "Saved LTO renewal requirement ({$item}).",
                    subject: $row,
                    newValues: [
                        'item' => $item,
                        'version' => $row->version,
                        'renewal' => true,
                        'renewal_cycle' => $cycle,
                        ...(isset($data['preset_id']) ? ['preset_id' => (int) $data['preset_id']] : []),
                        ...($indices ? ['removed_attachments' => count($indices)] : []),
                        ...(isset($data['signed_and_notarized']) ? ['signed_and_notarized' => true] : []),
                        ...($manualOverride ? ['manual_override' => true] : []),
                    ],
                    request: $request,
                );

                return $row;
            });
        } catch (\Throwable $error) {
            $disk->delete([...array_column($uploaded, 'path'), ...$archived]);
            throw $error;
        }
        DB::afterCommit(fn () => $disk->delete(array_column($replaced, 'path')));

        $payload = $this->renewalPresentation($accreditation, $row);
        if ($scanResult !== null) {
            $payload['matched'] = $scanResult['matched'];
            $payload['manual_override'] = $manualOverride;
            $payload['message'] = $scanResult['matched']
                ? 'Signed and notarized form verified and fields filled from the document.'
                : 'Signed and notarized form approved and uploaded after manual check.';
        }
        if ($isAccreditation) {
            $payload['renewal_overview'] = $this->renewalOverview(Carbon::parse($row->fields['validity-date']));
        }

        return response()->json($payload);
    }

    public function renewalFile(Request $request, LtoAccreditation $accreditation, string $item, int $index): StreamedResponse
    {
        abort_unless($accreditation->site, 404);
        $reference = LtoDraftItem::renewalReference($accreditation->site->reference_code);
        $cycle = $this->renewalCycle($request, $accreditation);
        $row = $this->drafts($request)->where('reference', $reference)->where('renewal_cycle', $cycle)
            ->where('item_key', $item)->firstOrFail();
        $file = $row->files[$index] ?? null;
        abort_unless($file && $request->integer('version') === $row->version, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->fileExists($file['path']), 404);

        return $disk->response($file['path'], $file['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('preview') ? 'inline' : 'attachment');
    }

    private function renewalDealership(LtoAccreditation $accreditation): array
    {
        $site = $accreditation->site;

        return [
            'reference_code' => $site->reference_code,
            'operating_name' => $site->operating_name,
            'company_code' => (string) $site->company_id,
            'legal_name' => $site->company?->legal_name ?? '',
            'facility_classification' => $site->facility_classification,
            'address' => $site->isDndProposal()
                ? $site->lease?->site_address
                : ($site->lease_reference_address ?: $site->company?->legal_address),
            'accreditation_number' => $accreditation->accreditation_number ?? '',
            'expires_on' => $accreditation->expires_on->toDateString(),
        ];
    }

    private function renewalLockedFields(LtoAccreditation $accreditation, ?string $priorExpiry = null): array
    {
        $dealership = $this->renewalDealership($accreditation);

        return [
            'prior-accreditation-number' => (string) ($dealership['accreditation_number'] ?? ''),
            'prior-expiry-date' => $priorExpiry ?? $dealership['expires_on'],
            'business-name' => (string) ($dealership['legal_name'] ?? ''),
            'business-address' => (string) ($dealership['address'] ?? ''),
        ];
    }

    private function renewalPresentation(LtoAccreditation $accreditation, LtoDraftItem $row): array
    {
        return $row->presentation(fn (int $index) => route('sales-support.renewals.file', [
            $accreditation, $row->item_key, $index, 'version' => $row->version,
            ...($row->renewal_cycle > 1 ? ['cycle' => $row->renewal_cycle] : []),
        ]));
    }

    private function renewalPermitEvidence(LtoAccreditation $accreditation, int $cycle, ?LtoDraftItem $certificate): array
    {
        $evidence = [];
        foreach ($certificate?->permit_evidence ?? [] as $type => $file) {
            $evidence[$type] = [
                'name' => $file['name'],
                'url' => PermitComplianceStorage::hasFile($file['path'])
                    ? route('sales-support.renewals.permit-evidence', ['accreditation' => $accreditation, 'cycle' => $cycle, 'fileType' => $type])
                    : null,
            ];
        }

        return $evidence;
    }

    public function renewalPermitEvidenceFile(Request $request, LtoAccreditation $accreditation, string $fileType, PermitComplianceStorage $storage): StreamedResponse
    {
        $cycle = $this->renewalCycle($request, $accreditation);
        abort_unless($accreditation->site && $cycle <= $accreditation->completed_renewal_cycle, 404);
        $certificate = $this->drafts($request)
            ->where('reference', LtoDraftItem::renewalReference($accreditation->site->reference_code))
            ->where('renewal_cycle', $cycle)->where('item_key', LtoDraftItem::ACCREDITATION_KEY)->firstOrFail();
        $file = $certificate->permit_evidence[$fileType] ?? null;
        abort_unless($file, 404);

        return $request->boolean('preview')
            ? $storage->inline($file['path'], $file['name'])
            : $storage->download($file['path'], $file['name']);
    }

    private function renewalCycle(Request $request, LtoAccreditation $accreditation, int $default = 1): int
    {
        $cycle = filter_var($request->query('cycle', $default), FILTER_VALIDATE_INT);
        abort_unless($cycle >= 1 && $cycle <= $accreditation->nextRenewalCycle(), 404);

        return $cycle;
    }

    private function renewalOverview(CarbonInterface $expiry): array
    {
        $today = today(config('compliance.sla.timezone'));
        $expiresOn = $expiry->toDateString();
        $status = match (true) {
            $expiresOn < $today->toDateString() => 'expired',
            $expiresOn <= $today->addDays(LtoAccreditation::RENEWAL_NOTICE_DAYS)->toDateString() => 'expiring',
            default => 'active',
        };

        return ['status' => $status, 'label' => ucfirst($status).' · '.$expiry->format('M j, Y')];
    }

    public function businessPermitFile(
        Request $request,
        Site $site,
        string $fileType,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        abort_unless($site->isAvailableToPermits(), 404);
        $permit = $this->businessPermits->permitForSite($site);
        abort_unless($permit, 404);

        [$available, $path, $name] = match ($fileType) {
            'ctc' => [$permit->hasCtc(), $permit->ctc_file_path, $permit->ctc_original_file_name ?: basename((string) $permit->ctc_file_path)],
            'receipt' => [$permit->hasReceipt(), $permit->receipt_file_path, $permit->receipt_original_file_name ?: basename((string) $permit->receipt_file_path)],
            default => abort(404),
        };

        abort_unless($available && filled($path) && filled($name), 404);

        $response = $request->boolean('preview')
            ? $storage->inline((string) $path, (string) $name)
            : $storage->download((string) $path, (string) $name);
        if ($request->isMethod('GET')) {
            $request->user()->unreadNotifications()->where('type', SalesSupportBusinessPermitNotification::class)
                ->where('data->site_id', $site->id)->whereJsonContains('data->document_types', $fileType)
                ->update(['read_at' => now()]);
        }

        return $response;
    }

    private function ensureChecklistReadyForAccreditation(Builder $draft, ?Site $site, bool $lock = false): void
    {
        $documents = collect($this->businessPermits->requirementsForSite($site, $lock));
        $savedKeys = (clone $draft)->get(['item_key', 'files'])
            ->filter->hasRequiredEvidence()
            ->pluck('item_key')
            ->pipe(fn (Collection $keys) => $this->withPermitDocumentKeys($keys, $documents))
            ->unique();

        $allComplete = collect(LtoDraftItem::sections())->every(
            fn ($section) => collect($section['items'])->pluck('key')->diff($savedKeys)->isEmpty()
        );

        abort_unless(
            $allComplete,
            403,
            'Complete all LTO application checklist requirements before recording LTO Accreditation.'
        );
    }

    private function ensureRenewalReadyForAccreditation(Builder $draft, LtoAccreditation $accreditation, int $cycle): array
    {
        $savedKeys = (clone $draft)->get(['item_key', 'files'])->filter->hasRequiredEvidence()->pluck('item_key');
        $documents = $this->businessPermits->requirementsForSite($accreditation->site, lock: true);
        if ($accreditation->inventoryTask($cycle)->first()?->hasSignedFile()) {
            $savedKeys->push('unsold_units');
        }
        $progress = $this->sectionProgress(
            collect(LtoDraftItem::renewalSections()),
            $this->withPermitDocumentKeys($savedKeys, collect($documents)),
        );

        abort_unless(
            array_diff($progress, ['Completed']) === [],
            403,
            'Complete all LTO renewal checklist requirements before recording LTO Accreditation.'
        );

        return $documents;
    }

    private function mergeBusinessPermitSaved(Collection $saved, array $documents): Collection
    {
        foreach ($documents as $doc) {
            if (! $doc['completes_requirement']) {
                $saved->forget($doc['key']);
            } else {
                $saved->put($doc['key'], [
                    'version' => 1,
                    'fields' => [],
                    'files' => [
                        [
                            'name' => $doc['file_name'],
                            'url' => $doc['download_url'],
                        ],
                    ],
                ]);
            }
        }

        return $saved;
    }
}
