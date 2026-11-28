<?php

namespace App\Support;

use Carbon\CarbonImmutable;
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

    public static function build(array $entries, array $draft, array $steps, string $filter, CarbonImmutable $today, string $search, string $region): array
    {
        $rows = collect();
        $missingCounts = ['business' => 0, 'lease' => 0, 'project' => 0, 'missing' => 0];
        $sections = collect($steps)->where('id', '!=', 'review')->pluck('label', 'id');

        foreach ($entries as $entry) {
            $isDraft = $entry['is_session_draft'];
            $example = DndDashboardExamples::APPLICATIONS[$entry['id']] ?? ['done' => [], 'missing' => []];
            $groups = self::FILE_GROUPS;
            if ($isDraft) {
                $groups['project'] = self::projectFiles($draft);
                $missing = array_filter(array_unique(array_merge(...array_values($groups))), fn ($key) => blank(data_get($draft, $key)));
                $done = $entry['completed_section_ids'];
                $updated = $draft['saved_at_iso'] ?? null;
            } else {
                $missing = $example['missing'];
                $done = $example['done'];
                $updated = str_replace(' · ', ' ', $entry['updated_at']);
            }

            $tags = ['applications', $entry['status'] === 'completed' ? 'completed' : 'pending'];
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
                'region' => ($isDraft ? data_get($draft, 'lease.region') : $example['region'] ?? null) ?: 'Region not recorded',
                'url' => $isDraft ? route('dnd.dealer-development.create') : route('dnd.dealer-development.index', ['search' => $entry['reference']]),
            ];
            $progress = [];
            foreach ($sections as $id => $label) {
                $progress[$label] = match (true) {
                    in_array($id, $done, true) => 'Completed',
                    $entry['stage_id'] === $id && $entry['status'] !== 'draft' => 'In Progress',
                    default => 'Pending',
                };
            }

            $stamp = filled($updated) ? CarbonImmutable::parse($updated, $today->timezone)->setTimezone($today->timezone) : null;
            $rows->push($dealer + [
                'type' => 'Dealer Application', 'subject' => $entry['company_name'], 'updated' => $stamp,
                'progress' => $progress, 'prerequisites' => [], 'validity' => null, 'tags' => $tags,
                'missing_files' => array_map(self::fileLabel(...), array_unique($visibleMissing)),
            ]);

            $renewal = DndDashboardExamples::RENEWALS[$entry['id']] ?? null;
            $leaseEnd = data_get($draft, 'lease.end_date');
            if ($isDraft && is_string($leaseEnd) && CarbonImmutable::canBeCreatedFromFormat($leaseEnd, 'Y-m-d')) {
                $end = CarbonImmutable::createFromFormat('!Y-m-d', $leaseEnd, $today->timezone);
                if ($end && $end->lte($today->addMonthsNoOverflow(12))) {
                    $renewal = [
                        'document' => 'Lease Contract', 'lease' => true, 'validity' => $end->toDateString(),
                        'updated' => $stamp, 'progress' => 'review',
                        'prerequisites' => ['Signed renewal agreement' => false, 'New lease end date' => false],
                    ];
                }
            }
            if ($renewal) {
                $rows->push($dealer + self::renewalRow($renewal, $today));
            }
        }

        $counts = [];
        foreach (['applications', 'pending', 'completed', 'renewals', 'expiring', 'expired'] as $key) {
            $counts[$key] = self::matching($rows, $key)->count();
        }
        $counts += $missingCounts;
        $counts['all'] = $rows->count();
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
        if ($contractors->count() > 1) {
            $files[] = 'project_plan.bid_comparison_file';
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
            $end->lte($window) => 'Expiring',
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
