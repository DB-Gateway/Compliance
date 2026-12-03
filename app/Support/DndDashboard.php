<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class DndDashboard
{
    private const FILE_GROUPS = [
        'business' => [
            'lease.lease_contract_file', 'lease.tax_declaration_file', 'lease.rpt_file',
            'project_plan.building_permit_file', 'project_plan.occupancy_permit_file',
        ],
        'lease' => [
            'lease.lease_contract_file', 'lease.tax_declaration_file', 'lease.rpt_file', 'lease.site_plan_file',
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
        $started = [
            'dealer-information' => array_any(Arr::only($state, [
                'company_id', 'dealer_name', 'proposed_location', 'facility_classification', 'facility_type',
            ]), $hasValue),
            'documents' => filled($documents['business_plan']['status'])
                || filled($documents['business_plan']['final_plan_file'])
                || $documents['notice_of_award']['status'] === 'received'
                || filled($documents['notice_of_award']['award_file'])
                || $documents['secretary_certificate']['notarization_status'] !== 'pending_notarization'
                || filled($documents['secretary_certificate']['notarized_file'])
                || $documents['other_documents']['dispatched'] === 'yes'
                || $documents['dealer_agreement']['status'] !== 'pending'
                || filled($documents['dealer_agreement']['executed_file']),
            'lease-details' => array_any($state['lease'], $hasValue),
            'project-plan-billing' => array_any(Arr::except($plan, ['contractors', 'disciplines', 'gateway_acceptance_status', 'soas']), $hasValue)
                || array_any($plan['soas'] ?? [], static fn (array $row) => array_any($row, $hasValue))
                || ($plan['gateway_acceptance_status'] ?? null) === 'accepted'
                || array_any($plan['contractors'], static fn ($row) => $row['awarded'] === 'yes'
                    || array_any(Arr::only($row, ['name', 'bid_comparison', 'award_reason', 'proposal_file', 'inspection_report_file']), $hasValue))
                || array_any($plan['disciplines'], static fn ($row) => $row['status'] !== 'pending' || filled($row['plan_file'])),
        ];
        $progress = [];
        foreach ($sections as $id => $label) {
            $progress[$label] = match (true) {
                in_array($id, $entry['completed_section_ids'], true) => 'Completed',
                $started[$id] ?? false => 'In Progress',
                default => 'Pending',
            };
        }

        return $progress;
    }

    public static function build(array $entries, array $steps, string $filter, CarbonImmutable $today, string $search, string $region): array
    {
        $rows = collect();
        $missingCounts = ['business' => 0, 'lease' => 0, 'project' => 0, 'missing' => 0];
        $sections = collect($steps)->where('id', '!=', 'review')->pluck('label', 'id')->all();

        foreach ($entries as $entry) {
            $state = $entry['state'];
            $groups = self::FILE_GROUPS;
            $groups['project'] = self::projectFiles($state);
            $missing = array_filter(array_unique(array_merge(...array_values($groups))), fn ($key) => blank(data_get($state, $key)));
            $updated = $entry['updated_iso'];

            $tags = ['applications', $entry['status'] === 'completed' ? 'completed' : 'incomplete'];
            $visibleMissing = [];
            foreach ($groups as $key => $files) {
                $outstanding = array_intersect($files, $missing);
                if ($filter === 'missing' || $filter === $key) {
                    $visibleMissing = array_merge($visibleMissing, $outstanding);
                }
                $count = count($outstanding);
                $missingCounts[$key] += $count;
                if ($count > 0) {
                    $tags[] = $key;
                }
            }
            if ($missing) {
                $tags[] = 'missing';
                $missingCounts['missing'] += count($missing);
            }

            $dealer = [
                'reference' => $entry['reference'],
                'dealer' => $entry['dealer_name'],
                'region' => data_get($state, 'lease.region') ?: 'Region not recorded',
                'url' => $entry['edit_url'],
            ];
            $stamp = filled($updated) ? CarbonImmutable::parse($updated, $today->timezone)->setTimezone($today->timezone) : null;
            $rows->push($dealer + [
                'type' => 'Dealer Application', 'subject' => $entry['company_name'], 'updated' => $stamp,
                'progress' => self::dealerProgress($entry, $sections), 'prerequisites' => [], 'validity' => null, 'tags' => $tags,
                'missing_files' => array_map(self::fileLabel(...), array_unique($visibleMissing)),
            ]);

            $renewal = null;
            $leaseEnd = data_get($state, 'lease.end_date');
            if (is_string($leaseEnd) && CarbonImmutable::canBeCreatedFromFormat($leaseEnd, 'Y-m-d')) {
                $end = CarbonImmutable::createFromFormat('!Y-m-d', $leaseEnd, $today->timezone);
                if ($end && $today->gte($end->subMonthsNoOverflow(12))) {
                    $renewal = [
                        'document' => 'Lease Contract', 'lease' => true, 'validity' => $end->toDateString(),
                        'updated' => $stamp, 'progress' => match (data_get($state, 'lease.renewal_intent')) {
                            'end' => 'completed', 'renew', 'extend' => 'preparing', default => 'review',
                        },
                        'prerequisites' => data_get($state, 'lease.renewal_intent') === 'end'
                            ? ['End at expiry' => true]
                            : ['Signed renewal agreement' => false, 'New lease end date' => false],
                    ];
                }
            }
            if ($renewal) {
                $rows->push($dealer + self::renewalRow($renewal, $today));
            }
        }

        $counts = [];
        foreach (['applications', 'incomplete', 'completed', 'renewals', 'expiring', 'expired'] as $key) {
            $counts[$key] = self::matching($rows, $key)->count();
        }
        $counts += $missingCounts;
        $counts['all'] = $rows->count();
        $filter = $filter === 'pending' ? 'incomplete' : $filter;
        $filter = array_key_exists($filter, $counts) ? $filter : 'all';

        $regions = $rows->pluck('region')->unique()->sort()->values();
        $matches = $rows->filter(fn ($row) => ($region === '' || $row['region'] === $region)
            && str_contains(mb_strtolower(implode(' ', [$row['reference'], $row['dealer'], $row['subject']])), mb_strtolower($search)));
        $typeCounts = ['all' => $matches->count(), 'applications' => self::matching($matches, 'applications')->count(),
            'renewals' => self::matching($matches, 'renewals')->count()];

        return [
            'regions' => $regions, 'region' => $region, 'search' => $search, 'typeCounts' => $typeCounts,
            'counts' => $counts, 'filter' => $filter,
            'rows' => self::matching($matches, $filter)->sortByDesc(fn ($row) => $row['updated']?->timestamp ?? 0)->values(),
        ];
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
        $window = $today->addMonthsNoOverflow($renewal['lease'] ? 12 : 2);
        $status = match (true) {
            $end->lt($today) => 'Expired',
            ($renewal['lease'] ? $today->gte($end->subMonthsNoOverflow(12)) : $end->lte($window)) => 'Expiring',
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
