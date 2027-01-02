<?php

namespace App\Support;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\SitePermit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class DndDashboard
{
    public const DOCUMENT_REQUEST_TITLE = 'Document request';

    public const DOCUMENT_REQUEST_TYPES = [
        'outgoing' => ['label' => 'Receive Documents', 'files' => 'company_document_needs', 'activity' => 'waiting_for_dealer_development'],
        'incoming' => ['label' => 'Submit Documents', 'files' => 'business_permit_document_needs', 'activity' => 'business'],
    ];

    public const DOCUMENT_FILTERS = [
        CorporateDocument::TYPE_FINANCIAL_STATEMENT => 'Financial Statement',
        CorporateDocument::TYPE_VAT_2303 => 'VAT',
        CorporateDocument::TYPE_SEC_REGISTRATION => 'SEC Registration',
        CorporateDocument::TYPE_GIS => 'GIS',
    ];

    public static function requestCompleted(array $entry, string $direction): bool
    {
        $documents = $direction === 'received' ? $entry['business_permit_documents'] : $entry['company_documents'];

        return $documents !== [] && collect($documents)->every(fn (array $document) => $document['passes_gate']);
    }

    public static function completedSentRequestCount(array $entry): int
    {
        return self::requestCompleted($entry, 'sent') ? 1 : 0;
    }

    private const FILE_GROUPS = [
        'business' => [
            'lease.lease_contract_file', 'lease.tax_declaration_file', 'lease.rpt_file',
            'project_plan.building_permit_file', 'project_plan.occupancy_permit_file',
        ],
        'lease' => [
            'lease.lease_contract_file', 'lease.tax_declaration_file', 'lease.rpt_file',
        ],
        'project' => [
            'project_plan.ocular_inspection_report_file', 'project_plan.final_architectural_plan_file',
            'project_plan.building_permit_file', 'project_plan.occupancy_permit_file',
            'project_plan.certificate_of_completion_file',
        ],
    ];

    public static function dealerProgress(array $entry, array $sections): array
    {
        $state = $entry['state'];
        $documents = $state['documents'];
        $plan = $state['project_plan'];
        $hasValue = static fn ($value) => trim((string) $value) !== '';
        $otherDocsDispatched = ($documents['other_documents']['dispatched'] ?? '') === 'yes';
        $started = [
            'dealer-information' => array_any(Arr::only($state, [
                'company_id', 'dealer_name', 'facility_classification', 'facility_type', 'facility_hub', 'remarks',
            ]), $hasValue),
            'documents' => filled($documents['business_plan']['status'])
                || filled($documents['business_plan']['final_plan_file'])
                || filled($documents['notice_of_award']['award_file'])
                || $documents['secretary_certificate']['notarization_status'] !== 'pending_notarization'
                || filled($documents['secretary_certificate']['notarized_file'])
                || $otherDocsDispatched
                || $documents['dealer_agreement']['status'] !== 'pending'
                || filled($documents['dealer_agreement']['executed_file'])
                || ($entry['has_company_documents'] ?? false),
            'lease-details' => array_any(array_intersect_key(
                $state['lease'], Arr::except(DealerDevelopmentController::defaultLeaseState(), ['site_plan_file'])
            ), $hasValue),
            'project-plan-billing' => array_any(Arr::except($plan, ['contractors', 'disciplines', 'gateway_acceptance_status', 'soas']), $hasValue)
                || array_any($plan['soas'] ?? [], static fn (array $row) => array_any(Arr::only($row, ['date', 'amount', 'paid', 'voucher', 'statement']), $hasValue))
                || ($plan['gateway_acceptance_status'] ?? null) === 'accepted'
                || array_any($plan['contractors'], static fn ($row) => $row['awarded'] === 'yes'
                    || array_any(Arr::only($row, ['name', 'bid_comparison', 'bid_comparison_file', 'award_reason', 'total_contract_cost', 'proposal_file', 'inspection_report_file']), $hasValue))
                || array_any($plan['disciplines'], static fn ($row) => $row['status'] !== 'pending' || filled($row['plan_file'])),
        ];
        $completedSections = array_fill_keys($entry['completed_section_ids'], true);

        $progress = [];
        foreach ($sections as $id => $label) {
            if ($id === 'lease-details' && ($state['property_tenure'] ?? 'leased') === Site::TENURE_OWNED) {
                $label = 'Site Details';
            }
            $progress[$label] = match (true) {
                $completedSections[$id] ?? false => 'Completed',
                $started[$id] ?? false => 'Pending',
                default => 'Not Started',
            };
        }

        return $progress;
    }

    public static function build(
        array $entries,
        array $steps,
        string $filter,
        CarbonImmutable $today,
        string $search,
        string $region,
        bool $forDnd = false,
    ): array {
        $rows = collect();
        $missingCounts = ['business' => 0, 'lease' => 0, 'project' => 0, 'missing' => 0];
        $sections = collect($steps)->where('implemented', true)->pluck('label', 'id')->all();
        $progressSections = $forDnd ? DealerApplication::LIFECYCLE_SECTIONS : $sections;

        foreach ($entries as $entry) {
            $state = $entry['state'];
            $groups = $forDnd ? Arr::except(self::FILE_GROUPS, ['business']) : self::FILE_GROUPS;
            if (($state['property_tenure'] ?? 'leased') === Site::TENURE_OWNED) {
                foreach (['business', 'lease'] as $group) {
                    if (isset($groups[$group])) {
                        $groups[$group] = array_values(array_diff($groups[$group], ['lease.lease_contract_file']));
                    }
                }
            }
            $groups['project'] = self::projectFiles($state);
            $missing = array_filter(array_unique(array_merge(...array_values($groups))), fn ($key) => blank(data_get($state, $key)));
            $updated = $entry['updated_iso'];

            $tags = ['applications', $entry['status'] === 'completed' ? 'completed' : 'incomplete'];
            $visibleMissing = [];
            foreach ($groups as $key => $files) {
                $outstanding = array_intersect($files, $missing);
                if ($filter === $key || (! $forDnd && $filter === 'missing')) {
                    $visibleMissing = array_merge($visibleMissing, $outstanding);
                }
                $count = count($outstanding);
                $missingCounts[$key] += $count;
                if ($count > 0) {
                    $tags[] = $key;
                }
            }
            if (! $forDnd && $missing) {
                $tags[] = 'missing';
                $missingCounts['missing'] += count($missing);
            }

            $entryUrl = $entry['edit_url'];
            $permitNeeds = $entry['business_permit_document_needs'] ?? [];
            $visiblePermitNeeds = [];
            if ($permitNeeds !== []) {
                $tags = [...$tags, 'missing', 'business'];
                if ($filter === 'missing' || $filter === 'business') {
                    foreach ($permitNeeds as $key => $label) {
                        $visiblePermitNeeds[] = ['label' => $label, 'url' => self::businessPermitDocumentUrl($entry, $key)];
                    }
                    $entryUrl = $visiblePermitNeeds[0]['url'];
                }
            }
            $companyNeeds = $forDnd ? ($entry['company_document_needs'] ?? []) : [];
            if ($forDnd && self::requestCompleted($entry, 'received')) {
                $tags[] = 'received_requests_completed';
            }
            if ($forDnd && self::requestCompleted($entry, 'sent')) {
                $tags[] = 'sent_requests_completed';
            }
            if ($companyNeeds !== []) {
                $tags = [...$tags, 'missing', 'waiting_for_dealer_development', ...array_keys($companyNeeds)];
                if (array_intersect_key($companyNeeds, CorporateDocument::SHARED_TYPES) !== []) {
                    $tags[] = 'outgoing_permits';
                }
                if (array_intersect_key($companyNeeds, CorporateDocument::BIR_TYPES) !== []) {
                    $tags[] = 'outgoing_bir';
                }
            }
            $visibleCompanyNeeds = in_array($filter, ['missing', 'waiting_for_dealer_development'], true)
                ? $companyNeeds : Arr::only($companyNeeds, [$filter]);
            if ($visibleCompanyNeeds !== []) {
                $entryUrl = self::outgoingDocumentRequestUrl($entry);
            }

            $projectDeadline = $forDnd ? self::projectDeadline($state['project_plan'], $today) : null;
            if ($projectDeadline !== null) {
                $tags = [...$tags, 'attention', 'project_end'];
                if (in_array($filter, ['attention', 'project_end'], true)) {
                    $entryUrl = self::sectionUrl($entry, 'project-plan-billing', 'section-project-plan-billing');
                }
            }

            if ($forDnd && $entry['status'] !== 'completed') {
                $remaining = array_diff(array_keys($sections), $entry['completed_section_ids']);
                $nextSection = reset($remaining);
                $tags[] = $nextSection === false && ! $entry['is_session_draft'] ? 'ready_to_complete' : 'in_progress';
                if ($filter === 'in_progress' && $nextSection !== false) {
                    $entryUrl = self::sectionUrl($entry, $nextSection, 'section-'.$nextSection);
                }
            }

            $dealer = [
                'reference' => $entry['reference'],
                'dealer' => $entry['dealer_name'],
                'dealer_status' => $entry['dealer_status'] ?? Site::DEALER_STATUS_ACTIVE,
                'region' => self::dealerRegion($entry),
                'url' => $entry['edit_url'],
            ];
            $stamp = filled($updated) ? CarbonImmutable::parse($updated, $today->timezone)->setTimezone($today->timezone) : null;
            $rows->push(['url' => $entryUrl] + $dealer + [
                'type' => 'Dealer Application', 'subject' => $entry['company_name'], 'updated' => $stamp,
                'progress' => self::dealerProgress($entry, $progressSections), 'prerequisites' => [], 'validity' => null, 'tags' => $tags,
                'missing_files' => array_map(self::fileLabel(...), array_unique($visibleMissing)),
                'company_document_needs' => $visibleCompanyNeeds,
                'business_permit_document_needs' => $visiblePermitNeeds,
                'completed_sent_requests' => $forDnd ? self::completedSentRequestCount($entry) : 0,
                'project_deadline' => $projectDeadline,
            ]);

            $end = self::savedDate(data_get($state, 'lease.applicable_end_date') ?: data_get($state, 'lease.end_date'), $today);
            if (($state['property_tenure'] ?? 'leased') !== 'owned' && $end && $today->gte($end->subMonthsNoOverflow(SiteLease::NOTICE_MONTHS))) {
                $decision = data_get($state, 'lease.renewal_intent');
                $renewal = $dealer + self::renewalRow([
                    'document' => 'Lease Contract', 'lease' => true, 'validity' => $end->toDateString(),
                    'updated' => $stamp, 'progress' => match ($decision) {
                        'end' => 'completed', 'renew', 'extend' => 'preparing', default => 'review',
                    },
                    'prerequisites' => $decision === 'end'
                        ? ['End at expiry' => true]
                        : ['Signed renewal agreement' => false, 'New lease end date' => false],
                ], $today);
                $leaseUrl = $forDnd && isset($entry['lease_id']) && $dealer['dealer_status'] === Site::DEALER_STATUS_ACTIVE
                    ? route('dnd.dealer-development.leases.show', $entry['lease_id'])
                    : null;
                if ($leaseUrl !== null) {
                    $renewal['url'] = $leaseUrl;
                }
                if ($forDnd && $decision !== 'end') {
                    $renewal['tags'] = [...$renewal['tags'], 'attention', 'lease_end'];
                    $renewal['lease_end_url'] = $leaseUrl !== null
                        ? $leaseUrl.'#lease-renewal-decision'
                        : self::sectionUrl($entry, 'lease-details', 'lease-renewal-decision');
                    if (in_array($filter, ['attention', 'lease_end'], true)) {
                        $renewal['url'] = $renewal['lease_end_url'];
                    }
                }
                $rows->push($renewal);
            }
        }

        $regions = $rows->pluck('region')->unique()->sort()->values();
        $matches = $rows->filter(fn ($row) => ($region === '' || $row['region'] === $region)
            && str_contains(mb_strtolower(implode(' ', [$row['reference'], $row['dealer'], $row['subject']])), mb_strtolower($search)));
        $countedRows = $forDnd ? $matches : $rows;
        $countKeys = ['applications', 'incomplete', 'completed', 'renewals', 'expiring', 'expired'];
        if ($forDnd) {
            $countKeys = [...$countKeys, 'in_progress', 'ready_to_complete', 'attention', 'lease_end', 'project_end',
                'missing', 'waiting_for_dealer_development', 'business', 'outgoing_permits', 'outgoing_bir',
                'received_requests_completed', 'sent_requests_completed', ...array_keys(self::DOCUMENT_FILTERS)];
        }
        $counts = array_fill_keys($countKeys, 0);
        $dealerStatusCounts = ['active' => 0, 'closed' => 0];
        $earliestLeaseEndTimestamp = null;
        $leaseEndUrl = null;
        foreach ($countedRows as $row) {
            foreach (array_unique($row['tags']) as $tag) {
                if (array_key_exists($tag, $counts)) {
                    $counts[$tag]++;
                }
            }
            if ($forDnd) {
                if (in_array('applications', $row['tags'], true)) {
                    $statusKey = ($row['dealer_status'] ?? Site::DEALER_STATUS_ACTIVE) === Site::DEALER_STATUS_CLOSED ? 'closed' : 'active';
                    $dealerStatusCounts[$statusKey]++;
                }
                if (in_array('lease_end', $row['tags'], true)) {
                    $ts = $row['validity']['date']->timestamp;
                    if ($earliestLeaseEndTimestamp === null || $ts < $earliestLeaseEndTimestamp) {
                        $earliestLeaseEndTimestamp = $ts;
                        $leaseEndUrl = $row['lease_end_url'] ?? null;
                    }
                }
            }
        }
        $counts += $missingCounts;
        $counts['all'] = $countedRows->count();
        $filter = $filter === 'pending' ? 'incomplete' : $filter;
        $filter = array_key_exists($filter, $counts) ? $filter : 'all';

        if ($forDnd) {
            $typeCounts = ['all' => $counts['all'], 'applications' => $counts['applications'], 'renewals' => $counts['renewals']];
        } else {
            $typeCounts = ['all' => $matches->count(), 'applications' => 0, 'renewals' => 0];
            foreach ($matches as $row) {
                if (in_array('applications', $row['tags'], true)) {
                    $typeCounts['applications']++;
                }
                if (in_array('renewals', $row['tags'], true)) {
                    $typeCounts['renewals']++;
                }
            }
        }
        $filteredRows = self::matching($matches, $filter);
        $filteredRows = in_array($filter, ['attention', 'lease_end', 'project_end'], true)
            ? $filteredRows->sortBy(fn ($row) => ($row['project_deadline']['date'] ?? $row['validity']['date'])->timestamp)
            : $filteredRows->sortByDesc(fn ($row) => $row['updated']?->timestamp ?? 0);

        return [
            'regions' => $regions, 'region' => $region, 'search' => $search, 'typeCounts' => $typeCounts,
            'counts' => $counts, 'dealerStatusCounts' => $dealerStatusCounts, 'filter' => $filter,
            'leaseEndUrl' => $leaseEndUrl,
            'rows' => $filteredRows->values(),
        ];
    }

    public static function dealerRegion(array $entry): string
    {
        return data_get($entry, 'state.lease.region') ?: 'Region not recorded';
    }

    public static function outgoingDocumentRequestUrl(array $entry): string
    {
        return self::sectionUrl($entry, 'corporate-documents', 'section-corporate-documents');
    }

    public static function businessPermitDocumentUrl(array $entry, string $key): string
    {
        $section = self::businessPermitSection($key);

        if (isset($entry['dealer_application_id'])) {
            return route('dnd.dealer-development.edit', [
                $entry['dealer_application_id'],
                'section' => $section,
                'document' => $key,
            ]).'#section-'.$section;
        }

        return $entry['edit_url'].'#section-'.$section;
    }

    private static function businessPermitSection(string $key): string
    {
        return in_array($key, SitePermit::CONSTRUCTION_BASELINE_TYPES, true) ? 'project-plan-billing' : 'lease-details';
    }

    private static function sectionUrl(array $entry, string $section, string $anchor): string
    {
        if (isset($entry['dealer_application_id'])) {
            return route('dnd.dealer-development.edit', [$entry['dealer_application_id'], 'section' => $section]).'#'.$anchor;
        }

        return route('dnd.dealer-development.create', ['section' => $section]).'#'.$anchor;
    }

    private static function savedDate(mixed $value, CarbonImmutable $today): ?CarbonImmutable
    {
        if (! is_string($value) || ! CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, $today->timezone);
    }

    private static function projectDeadline(array $project, CarbonImmutable $today): ?array
    {
        $target = self::savedDate($project['revised_target_date'] ?: $project['target_completion_date'], $today);
        if (filled($project['actual_end_date']) || $target === null || $today->lt($target->subMonthsNoOverflow(2))) {
            return null;
        }

        return ['date' => $target, 'status' => match (true) {
            $target->lt($today) => 'Overdue',
            $target->eq($today) => 'Due today',
            default => 'Due soon',
        }];
    }

    private static function matching(Collection $rows, string $filter): Collection
    {
        return $filter === 'all' ? $rows : $rows->filter(fn ($row) => in_array($filter, $row['tags'], true));
    }

    private static function fileLabel(string $path): string
    {
        $parts = explode('.', $path);
        $field = str_replace(['_file', '_'], ['', ' '], array_pop($parts));
        if (in_array('disciplines', $parts, true)) {
            return ucfirst(end($parts).' plan');
        }
        if (in_array('contractors', $parts, true)) {
            return 'Contractor '.((int) end($parts) + 1).' '.$field;
        }

        return $field === 'rpt' ? 'Real property tax document' : ucfirst($field);
    }

    private static function projectFiles(array $draft): array
    {
        $files = self::FILE_GROUPS['project'];
        $contractors = collect(data_get($draft, 'project_plan.contractors', []))->filter(fn ($row) => filled($row['name'] ?? null));
        foreach ($contractors as $index => $contractor) {
            $files[] = "project_plan.contractors.{$index}.proposal_file";
        }
        foreach (['mechanical', 'electrical', 'structural', 'plumbing', 'electronics'] as $discipline) {
            $prefix = "project_plan.disciplines.{$discipline}";
            if (data_get($draft, $prefix.'.status') !== 'not_applicable') {
                $files[] = $prefix.'.plan_file';
            }
        }

        return $files;
    }

    private static function renewalRow(array $renewal, CarbonImmutable $today): array
    {
        $end = CarbonImmutable::parse($renewal['validity'], $today->timezone)->startOfDay();
        $window = $today->addMonthsNoOverflow(2);
        $status = match (true) {
            $end->lt($today) => 'Expired',
            ($renewal['lease'] ? $today->gte($end->subMonthsNoOverflow(SiteLease::NOTICE_MONTHS)) : $end->lte($window)) => 'Expiring',
            default => 'Valid',
        };
        $stage = match ($renewal['progress']) {
            'completed' => 2,
            'preparing' => 1,
            default => 0,
        };
        $progress = [];
        foreach (['Not Started', 'In Progress', 'Completed'] as $index => $label) {
            $progress[$label] = match (true) {
                $index < $stage || $stage === 2 => 'Completed',
                $index === $stage => 'Current',
                default => 'Pending',
            };
        }

        return [
            'type' => 'Renewal', 'subject' => $renewal['document'],
            'updated' => $renewal['updated'] ? CarbonImmutable::parse($renewal['updated'], $today->timezone) : null,
            'progress' => $progress, 'prerequisites' => $renewal['prerequisites'],
            'validity' => ['date' => $end, 'status' => $status], 'tags' => ['renewals', strtolower($status)],
        ];
    }
}
