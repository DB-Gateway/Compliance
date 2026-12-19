<?php

namespace App\Services;

use App\Models\BusinessPermitApplication;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use App\Notifications\DndSupportingDocumentNotification;
use App\Services\PermitsLicenses\DocumentRenewalService;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminDashboardActivity
{
    public const TYPES = [
        'all' => 'All',
        'dealer_development' => 'Dealer Development',
        'permits' => 'Permits',
        'uploads' => 'Uploaded Files',
        'received_files' => 'Received Files',
        'renewals' => 'Renewals',
        'lto' => 'LTO',
    ];

    /** @var array<string, string> */
    private const SITE_FILE_LABELS = [
        'bp_final_file_input' => 'Business Plan',
        'noa_award_file_input' => 'Notice of Award',
        'sc_notarized_file_input' => "Secretary's Certificate",
        'da_executed_file_input' => 'Dealer Agreement',
        'lease_contract_file_input' => 'Lease Contract',
        'tax_declaration_file_input' => 'Tax Declaration',
        'rpt_file_input' => 'Real Property Tax (RPT)',
        'lease_site_plan_input' => 'Site Plan Blueprint',
        'pp_ocular_inspection_report_input' => 'Ocular Inspection Report',
        'pp_final_architectural_plan_input' => 'Final Architectural Plan',
        'pp_bid_comparison_input' => 'Bid Comparison Report',
        'pp_building_permit_file_input' => 'Building Permit',
        'pp_occupancy_permit_file_input' => 'Occupancy Permit',
        'pp_certificate_of_completion_input' => 'Certificate of Completion',
    ];

    private const MAX_PER_SOURCE = 25;

    private const MAX_VISIBLE_ROWS = 20;

    /**
     * Build the structured operational user activity feed for the System Admin Dashboard.
     *
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $timezone = ListFilters::timezone();
        $search = trim((string) $request->query('search', ''));
        $rawActivity = trim((string) $request->query('activity', ''));
        $filter = $rawActivity !== '' && array_key_exists($rawActivity, self::TYPES) ? $rawActivity : 'all';
        $status = trim((string) $request->query('status', ''));
        $dealer = trim((string) $request->query('dealer', ''));

        $items = collect()
            ->concat($this->dealerDevelopmentItems())
            ->concat($this->sitePermitItems())
            ->concat($this->businessPermitItems())
            ->concat($this->corporateDocumentItems())
            ->concat($this->siteFileUploadItems())
            ->concat($this->receivedFileItems())
            ->concat($this->leaseRenewalItems())
            ->concat($this->ltoItems())
            ->filter(fn (array $row) => $row['timestamp'] instanceof CarbonInterface)
            ->sortByDesc(fn (array $row) => $row['timestamp']->getTimestamp())
            ->values();

        $statusOptions = $items->pluck('status_label')
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $label) => [$label => $label])
            ->all();

        $dealerOptions = $items->pluck('entity_name')
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();

        if ($status !== '' && ! array_key_exists($status, $statusOptions)) {
            $status = '';
        }

        if ($dealer !== '' && ! array_key_exists($dealer, $dealerOptions)) {
            $dealer = '';
        }

        $matchingFilters = $items->filter(function (array $row) use ($search, $status, $dealer): bool {
            if ($status !== '' && $row['status_label'] !== $status) {
                return false;
            }

            if ($dealer !== '' && $row['entity_name'] !== $dealer) {
                return false;
            }

            if ($search !== '') {
                $haystack = implode(' ', [
                    $row['category_label'],
                    $row['reference'],
                    $row['entity_name'],
                    $row['entity_meta'],
                    $row['activity_title'],
                    $row['activity_detail'],
                    $row['status_label'],
                    $row['actor_name'],
                    $row['actor_role'],
                ]);

                if (! Str::contains($haystack, $search, ignoreCase: true)) {
                    return false;
                }
            }

            return true;
        })->values();

        $countsByType = $matchingFilters->countBy('category');
        $counts = ['all' => $matchingFilters->count()];
        foreach (array_keys(self::TYPES) as $key) {
            if ($key !== 'all') {
                $counts[$key] = (int) $countsByType->get($key, 0);
            }
        }

        $visibleRows = ($filter === 'all'
            ? $matchingFilters
            : $matchingFilters->where('category', $filter)->values()
        )->values();
        $visibleRows = \App\Support\WorkflowPagination::fromRows($request, $visibleRows, [
            'search' => $search, 'activity' => $filter === 'all' ? '' : $filter, 'status' => $status, 'dealer' => $dealer,
        ], 5)->fragment('recent-admin-activity');

        $typeOptions = array_diff_key(self::TYPES, ['all' => true]);

        return [
            'rows' => $visibleRows,
            'counts' => $counts,
            'total' => $items->count(),
            'filter' => $filter,
            'search' => $search,
            'status' => $status,
            'dealer' => $dealer,
            'types' => self::TYPES,
            'type_options' => $typeOptions,
            'status_options' => $statusOptions,
            'dealer_options' => $dealerOptions,
            'timezone' => $timezone,
        ];
    }

    private function dealerDevelopmentItems(): Collection
    {
        return DealerApplication::query()
            ->with(['site.company:id,legal_name', 'creator:id,name,system_role', 'updater:id,name,system_role'])
            ->whereHas('site')
            ->orderByDesc('updated_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get()
            ->map(function (DealerApplication $application): array {
                $site = $application->site;
                $actor = $application->updater ?? $application->creator;
                $isCompleted = $application->status === 'completed';
                $isNew = ! $isCompleted && $application->created_at && $application->updated_at
                    && $application->created_at->equalTo($application->updated_at);
                $stageLabel = DealerApplication::LIFECYCLE_SECTIONS[$application->current_stage]
                    ?? Str::headline((string) ($application->current_stage ?: 'dealer-information'));
                if ($application->current_stage === 'lease-details' && $site->property_tenure === 'owned') {
                    $stageLabel = 'Site Details';
                }

                return [
                    'category' => 'dealer_development',
                    'category_label' => 'Dealer Development',
                    'category_variant' => 'info',
                    'reference' => $application->reference_code,
                    'entity_name' => $site->operating_name ?: 'Untitled Dealer',
                    'entity_meta' => $this->joinMeta([$site->company?->legal_name, $site->region]),
                    'activity_title' => $isCompleted
                        ? 'Dealer Application Completed'
                        : ($isNew ? 'Dealer Application Created' : 'Dealer Application Updated'),
                    'activity_detail' => $isCompleted ? 'All workflow sections finalized' : "Stage: {$stageLabel}",
                    'status_label' => $isCompleted ? 'Completed' : 'In Progress',
                    'status_variant' => $isCompleted ? 'resolved' : 'in-progress',
                    'actor_name' => $actor?->name ?? 'DND Team',
                    'actor_role' => $actor?->role_display_name ?? 'Dealers Network Development',
                    'timestamp' => $application->updated_at ?? $application->created_at,
                    'url' => $isCompleted
                        ? route('dnd.dealer-development.completed', $application)
                        : route('dnd.dealer-development.edit', $application),
                ];
            });
    }

    private function sitePermitItems(): Collection
    {
        return SitePermit::query()
            ->with(['site.company:id,legal_name', 'uploader:id,name,system_role'])
            ->whereHas('site')
            ->orderByDesc('updated_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get()
            ->map(function (SitePermit $permit): array {
                $site = $permit->site;
                $isRenewal = (int) $permit->version_number > 1;
                $permitLabel = $permit->typeLabel();

                $statusLabel = match (true) {
                    $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH => 'Address Review',
                    $permit->address_check_status === SitePermit::ADDRESS_CONFIRMED_SAME_SITE => 'Confirmed',
                    $isRenewal => 'Renewed',
                    default => 'On File',
                };
                $statusVariant = match ($statusLabel) {
                    'Address Review' => 'danger',
                    'Confirmed', 'Renewed' => 'resolved',
                    default => 'info',
                };

                $canOpenRenewal = $isRenewal
                    && $permit->permit_type !== SitePermit::TYPE_BIR_REGISTRATION_OCN
                    && array_key_exists($permit->permit_type, SitePermit::TYPES);

                return [
                    'category' => $isRenewal ? 'renewals' : 'permits',
                    'category_label' => $isRenewal ? 'Renewal' : 'Permits',
                    'category_variant' => $isRenewal ? 'in-progress' : 'under-review',
                    'reference' => $permit->permit_number ?: $site->reference_code,
                    'entity_name' => $site->operating_name ?: 'Dealership Site',
                    'entity_meta' => $this->joinMeta([$site->company?->legal_name, $site->region]),
                    'activity_title' => $isRenewal ? "Renewed {$permitLabel}" : "Recorded {$permitLabel}",
                    'activity_detail' => $this->joinMeta([
                        'v'.max(1, (int) $permit->version_number),
                        $permit->original_file_name,
                    ]),
                    'status_label' => $statusLabel,
                    'status_variant' => $statusVariant,
                    'actor_name' => $permit->uploader?->name ?? 'Permits & Licenses',
                    'actor_role' => $permit->uploader?->role_display_name ?? 'Permits & Licenses',
                    'timestamp' => $permit->updated_at ?? $permit->created_at,
                    'url' => $canOpenRenewal
                        ? route('permits-licenses.renewals.document.show', [
                            'site' => $site,
                            'documentType' => $permit->permit_type,
                        ])
                        : route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']),
                ];
            });
    }

    private function businessPermitItems(): Collection
    {
        return BusinessPermitApplication::query()
            ->with(['site.company:id,legal_name', 'starter:id,name,system_role', 'issuer:id,name,system_role'])
            ->whereHas('site')
            ->orderByDesc('updated_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get()
            ->map(function (BusinessPermitApplication $application): array {
                $site = $application->site;
                $isRenewal = $application->application_type === BusinessPermitApplication::TYPE_RENEWAL;
                $actor = $application->issuer ?? $application->starter;
                $statusLabel = BusinessPermitApplication::STATUSES[$application->status]
                    ?? Str::headline((string) $application->status);
                $statusVariant = match ($application->status) {
                    BusinessPermitApplication::STATUS_ISSUED => 'resolved',
                    BusinessPermitApplication::STATUS_LGU_CORRECTION => 'danger',
                    BusinessPermitApplication::STATUS_SUBMITTED => 'info',
                    default => 'in-progress',
                };

                $detailParts = [];
                if ($application->issued_permit_number) {
                    $detailParts[] = "Permit #{$application->issued_permit_number}";
                }
                if ($application->permit_original_file_name) {
                    $detailParts[] = $application->permit_original_file_name;
                }
                if ($detailParts === []) {
                    $detailParts[] = $isRenewal ? 'Annual Business Permit Renewal' : 'New Business Permit Filing';
                }

                return [
                    'category' => $isRenewal ? 'renewals' : 'permits',
                    'category_label' => $isRenewal ? 'Renewal' : 'Permits',
                    'category_variant' => $isRenewal ? 'in-progress' : 'under-review',
                    'reference' => $application->application_reference ?: "BP-#{$application->id}",
                    'entity_name' => $site->operating_name ?: 'Dealership Site',
                    'entity_meta' => $this->joinMeta([$site->company?->legal_name, $site->region]),
                    'activity_title' => $isRenewal
                        ? "Business Permit Renewal ({$application->permit_year})"
                        : "Business Permit Application ({$application->permit_year})",
                    'activity_detail' => $this->joinMeta($detailParts),
                    'status_label' => $statusLabel,
                    'status_variant' => $statusVariant,
                    'actor_name' => $actor?->name ?? 'Permits & Licenses',
                    'actor_role' => $actor?->role_display_name ?? 'Permits & Licenses',
                    'timestamp' => $application->updated_at ?? $application->created_at,
                    'url' => $isRenewal
                        ? route('permits-licenses.renewals.document.show', [
                            'site' => $site,
                            'documentType' => DocumentRenewalService::TYPE_BUSINESS_PERMIT,
                        ])
                        : route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']),
                ];
            });
    }

    private function corporateDocumentItems(): Collection
    {
        return CorporateDocument::query()
            ->with(['company:id,legal_name', 'site:id,operating_name,region', 'uploader:id,name,system_role'])
            ->whereHas('company')
            ->orderByDesc('created_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get()
            ->map(function (CorporateDocument $doc): array {
                $version = max(1, (int) $doc->version_number);
                $isUpdate = $version > 1;
                $docLabel = $doc->typeLabel();

                return [
                    'category' => 'uploads',
                    'category_label' => 'Uploaded File',
                    'category_variant' => 'open',
                    'reference' => $doc->document_number ?: "DOC-v{$version}",
                    'entity_name' => $doc->site?->operating_name ?: $doc->company->legal_name,
                    'entity_meta' => $doc->site
                        ? $this->joinMeta([$doc->company->legal_name, $doc->site->region])
                        : 'Company Repository',
                    'activity_title' => ($isUpdate ? 'Updated ' : 'Uploaded ').$docLabel,
                    'activity_detail' => $this->joinMeta(["v{$version}", $doc->downloadName()]),
                    'status_label' => $isUpdate ? 'New Version' : 'Uploaded',
                    'status_variant' => 'resolved',
                    'actor_name' => $doc->uploader?->name ?? 'Compliance Team',
                    'actor_role' => $doc->uploader?->role_display_name ?? 'Document Upload',
                    'timestamp' => $doc->created_at ?? $doc->updated_at,
                    'url' => route('permits-licenses.company-documents.show', $doc->company_id),
                ];
            });
    }

    private function siteFileUploadItems(): Collection
    {
        return SiteFile::query()
            ->with(['site.company:id,legal_name', 'site.dealerApplication:id,site_id,reference_code,status', 'uploader:id,name,system_role'])
            ->whereHas('site')
            ->where('file_path', '!=', '')
            ->orderByDesc('created_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get()
            ->map(function (SiteFile $file): array {
                $site = $file->site;
                $app = $site->dealerApplication;
                $contextLabel = $this->siteFileContextLabel($file->context);

                $url = $app
                    ? ($app->status === 'completed'
                        ? route('dnd.dealer-development.completed', $app)
                        : route('dnd.dealer-development.edit', $app))
                    : route('permits-licenses.sites.show', $site);

                return [
                    'category' => 'uploads',
                    'category_label' => 'Uploaded File',
                    'category_variant' => 'open',
                    'reference' => $app?->reference_code ?: ($site->reference_code ?: "FILE-#{$file->id}"),
                    'entity_name' => $site->operating_name ?: 'Dealership Site',
                    'entity_meta' => $this->joinMeta([$site->company?->legal_name, $site->region]),
                    'activity_title' => "Uploaded {$contextLabel}",
                    'activity_detail' => $file->original_file_name ?: $contextLabel,
                    'status_label' => 'Uploaded',
                    'status_variant' => 'resolved',
                    'actor_name' => $file->uploader?->name ?? 'Team Member',
                    'actor_role' => $file->uploader?->role_display_name ?? 'Dealer Development',
                    'timestamp' => $file->created_at ?? $file->updated_at,
                    'url' => $url,
                ];
            });
    }

    private function receivedFileItems(): Collection
    {
        if (! Schema::hasTable('notifications')) {
            return collect();
        }

        $handoffTypes = [
            BusinessPermitFilesReceived::class,
            DndSupportingDocumentNotification::class,
        ];

        $rawRows = \App\Services\Dnd\DeferredDealerNotifications::excludePaused(DB::table('notifications'))
            ->whereIn('type', $handoffTypes)
            ->orderByDesc('created_at')
            ->limit(60)
            ->get();

        if ($rawRows->isEmpty()) {
            return collect();
        }

        $siteIds = [];
        $appIds = [];
        $decodedRows = [];

        foreach ($rawRows as $row) {
            $payload = json_decode((string) $row->data, true);
            if (! is_array($payload)) {
                continue;
            }
            if (! empty($payload['site_id'])) {
                $siteIds[] = (int) $payload['site_id'];
            }
            if (! empty($payload['dealer_application_id'])) {
                $appIds[] = (int) $payload['dealer_application_id'];
            }
            $decodedRows[] = ['row' => $row, 'payload' => $payload];
        }

        $sitesById = $siteIds !== []
            ? Site::query()->with('company:id,legal_name')->whereIn('id', array_unique($siteIds))->get()->keyBy('id')
            : collect();
        $appsById = $appIds !== []
            ? DealerApplication::query()->with('site.company:id,legal_name')->whereIn('id', array_unique($appIds))->get()->keyBy('id')
            : collect();

        $seenKeys = [];
        $results = collect();

        foreach ($decodedRows as $entry) {
            $row = $entry['row'];
            $payload = $entry['payload'];
            $createdAt = Carbon::parse($row->created_at, 'UTC');
            $title = (string) ($payload['title'] ?? 'Files received');
            $message = (string) ($payload['message'] ?? '');

            // Deduplicate fan-out notifications dispatched to multiple recipients for the same handoff.
            $dedupeKey = implode('|', [$row->type, $title, $message, $createdAt->format('Y-m-d H:i')]);
            if (isset($seenKeys[$dedupeKey])) {
                continue;
            }
            $seenKeys[$dedupeKey] = true;

            $isPermitsHandoff = $row->type === BusinessPermitFilesReceived::class;
            $site = $isPermitsHandoff
                ? $sitesById->get((int) ($payload['site_id'] ?? 0))
                : $appsById->get((int) ($payload['dealer_application_id'] ?? 0))?->site;
            $app = ! $isPermitsHandoff
                ? $appsById->get((int) ($payload['dealer_application_id'] ?? 0))
                : null;

            $senderTeam = 'Supporting Team';
            if ($isPermitsHandoff) {
                $senderTeam = 'DND → Permits & Licenses';
            } elseif (Str::startsWith($message, 'BIR ')) {
                $senderTeam = 'BIR Team → DND';
            } else {
                $senderTeam = 'Permits & Licenses → DND';
            }

            $resolvedUrl = match (true) {
                $isPermitsHandoff && $site !== null => route('permits-licenses.sites.show', [
                    'site' => $site,
                    'tab' => 'permits',
                    'section' => 'business-permit',
                ]),
                ! $isPermitsHandoff && $app !== null => route('dnd.dealer-development.edit', [
                    'dealerApplication' => $app,
                    'section' => 'documents',
                ]).'#part-d-other-documents',
                default => $this->normalizeActionUrl($payload['action_url'] ?? null),
            };

            $results->push([
                'category' => 'received_files',
                'category_label' => 'Received File',
                'category_variant' => 'closed',
                'reference' => $app?->reference_code ?: ($site?->reference_code ?: 'HANDOFF'),
                'entity_name' => $site?->operating_name ?: ($site?->company?->legal_name ?: 'Dealership Handoff'),
                'entity_meta' => $this->joinMeta([$site?->company?->legal_name, $site?->region]),
                'activity_title' => $title,
                'activity_detail' => $message,
                'status_label' => 'Received',
                'status_variant' => 'closed',
                'actor_name' => $isPermitsHandoff ? 'Permits & Licenses' : 'DND Team',
                'actor_role' => $senderTeam,
                'timestamp' => $createdAt,
                'url' => $resolvedUrl,
            ]);

            if ($results->count() >= self::MAX_PER_SOURCE) {
                break;
            }
        }

        return $results;
    }

    private function leaseRenewalItems(): Collection
    {
        return SiteLease::query()
            ->with(['site.company:id,legal_name', 'site.dealerApplication.updater:id,name,system_role', 'site.dealerApplication.creator:id,name,system_role'])
            ->whereHas('site')
            ->whereNotNull('renewal_intent')
            ->where('renewal_intent', '!=', '')
            ->orderByDesc('updated_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get()
            ->map(function (SiteLease $lease): array {
                $site = $lease->site;
                $app = $site->dealerApplication;
                $actor = $app?->updater ?? $app?->creator;
                $intentLabel = match ($lease->renewal_intent) {
                    'renew' => 'Renew Lease',
                    'extend' => 'Extend Lease',
                    'end' => 'End Lease',
                    default => Str::headline((string) $lease->renewal_intent),
                };
                $duration = $lease->renewal_duration_months ? "{$lease->renewal_duration_months} months" : null;

                return [
                    'category' => 'renewals',
                    'category_label' => 'Renewal',
                    'category_variant' => 'in-progress',
                    'reference' => $app?->reference_code ?: ($site->reference_code ?: "LEASE-#{$lease->id}"),
                    'entity_name' => $site->operating_name ?: 'Dealership Lease',
                    'entity_meta' => $this->joinMeta([$site->company?->legal_name, $site->region]),
                    'activity_title' => 'Lease Renewal Decision',
                    'activity_detail' => $this->joinMeta([
                        $intentLabel,
                        $duration,
                        $lease->end_date ? 'Ends '.$lease->end_date->format('M j, Y') : null,
                    ]),
                    'status_label' => $intentLabel,
                    'status_variant' => $lease->renewal_intent === 'end' ? 'danger' : 'in-progress',
                    'actor_name' => $actor?->name ?? 'DND Team',
                    'actor_role' => $actor?->role_display_name ?? 'Dealers Network Development',
                    'timestamp' => $lease->updated_at ?? $lease->created_at,
                    'url' => $app ? route('dnd.dealer-development.edit', ['dealerApplication' => $app, 'section' => 'lease-details']) : null,
                ];
            });
    }

    private function ltoItems(): Collection
    {
        if (! Schema::hasTable('lto_draft_items')) {
            return collect();
        }

        $items = LtoDraftItem::query()
            ->orderByDesc('updated_at')
            ->limit(self::MAX_PER_SOURCE)
            ->get();

        if ($items->isEmpty()) {
            return collect();
        }

        $users = User::query()
            ->whereIn('id', $items->pluck('user_id')->filter()->unique()->all())
            ->get(['id', 'name', 'system_role'])
            ->keyBy('id');

        $dealerRefs = $items->pluck('reference')->filter()->unique()->values()->all();
        $appsByRef = $dealerRefs !== []
            ? DealerApplication::query()
                ->with('site.company:id,legal_name')
                ->whereIn('reference_code', $dealerRefs)
                ->get()
                ->keyBy('reference_code')
            : collect();

        $itemLabels = collect(LtoDraftItem::sections())
            ->flatMap(fn (array $section) => $section['items'])
            ->mapWithKeys(fn (array $item) => [$item['key'] => $item['label']])
            ->all();

        return $items->map(function (LtoDraftItem $item) use ($users, $appsByRef, $itemLabels): array {
            $actor = $users->get($item->user_id);
            $app = $appsByRef->get($item->reference);
            $site = $app?->site;
            $label = $itemLabels[$item->item_key] ?? Str::headline((string) $item->item_key);
            $fileCount = is_array($item->files) ? count($item->files) : 0;

            return [
                'category' => 'lto',
                'category_label' => 'LTO',
                'category_variant' => 'neutral',
                'reference' => $item->reference ?: LtoDraftItem::REFERENCE,
                'entity_name' => $site?->operating_name ?: 'LTO Accreditation Requirement',
                'entity_meta' => $site
                    ? $this->joinMeta([$site->company?->legal_name, $site->region])
                    : 'Sales Support Workspace',
                'activity_title' => "Saved {$label}",
                'activity_detail' => $this->joinMeta([
                    "v{$item->version}",
                    $fileCount > 0 ? "{$fileCount} ".Str::plural('attachment', $fileCount) : null,
                ]),
                'status_label' => $item->version > 1 ? 'Updated' : 'Saved',
                'status_variant' => 'info',
                'actor_name' => $actor?->name ?? 'Sales Support',
                'actor_role' => $actor?->role_display_name ?? 'Sales Support',
                'timestamp' => $item->updated_at ?? $item->created_at,
                'url' => null, // Sales Support LTO routes are scoped exclusively to role:sales_support.
            ];
        });
    }

    private function siteFileContextLabel(?string $context): string
    {
        $key = (string) $context;
        if (isset(self::SITE_FILE_LABELS[$key])) {
            return self::SITE_FILE_LABELS[$key];
        }

        if (str_starts_with($key, 'pp_discipline_')) {
            $name = Str::between($key, 'pp_discipline_', '_file');

            return Str::headline($name).' Engineering Plan';
        }

        if (str_starts_with($key, 'pp_contractor_proposal_')) {
            return 'Contractor Proposal';
        }

        if (str_starts_with($key, 'pp_contractor_inspection_')) {
            return 'Contractor Inspection Report';
        }

        if (str_starts_with($key, 'pp_soa_statement_')) {
            return 'Billing SOA Statement';
        }

        if (str_starts_with($key, 'pp_soa_voucher_')) {
            return 'Billing Payment Voucher';
        }

        return Str::headline($key ?: 'Document');
    }

    private function normalizeActionUrl(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['path'])) {
            return null;
        }

        $path = $parsed['path'];
        if (! empty($parsed['query'])) {
            $path .= '?'.$parsed['query'];
        }
        if (! empty($parsed['fragment'])) {
            $path .= '#'.$parsed['fragment'];
        }

        return $path;
    }

    /**
     * @param  array<int, ?string>  $parts
     */
    private function joinMeta(array $parts): string
    {
        return implode(' · ', array_values(array_filter($parts, fn ($part) => is_string($part) && trim($part) !== '')));
    }
}
