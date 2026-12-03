<?php

namespace App\Services\Dnd;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\SiteFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CompletedDealerDossier
{
    public function __construct(
        private readonly DealerDevelopmentPersistence $persistence,
    ) {}

    /**
     * Build the read-only dossier view model synced from a completed dealer application.
     *
     * @return array<string, mixed>
     */
    public function build(DealerApplication $application): array
    {
        $application->loadMissing([
            'site.company',
            'site.lease',
            'site.projectPlan.contractors',
            'site.files',
        ]);

        $timezone = (string) config('compliance.sla.timezone', 'Asia/Manila');
        $state = $this->persistence->toFormState($application);
        $site = $application->site;
        $filesById = $site->files->keyBy('id');
        $companyId = (int) $site->company_id;
        $companyDocs = $this->persistence->corporateDocumentsByCompany($companyId)[$companyId] ?? [];

        $documentsRows = $this->buildDocumentRows($application, $state, $filesById, $companyDocs);
        $approvedDocsCount = count(array_filter($documentsRows, fn (array $row): bool => $row['is_complete']));

        $lease = $state['lease'];
        $leaseSchedule = $this->buildRentSchedule($lease);
        $leaseFiles = $this->buildLeaseFileRows($application, $filesById);
        $leaseFileCount = count(array_filter($leaseFiles, fn (array $row): bool => $row['has_file']));

        $projectPlan = $state['project_plan'];
        $projectFiles = $this->buildProjectFileRows($application, $projectPlan, $filesById);
        $projectFileCount = array_sum(array_map(fn (array $row): int => count($row['files']), $projectFiles));

        $completedAt = $application->updated_at?->timezone($timezone);

        return [
            'pageTitle' => ($state['dealer_name'] ?: 'Completed Dealer').' — Dealer Development',
            'header' => [
                'dealer_name' => $state['dealer_name'] ?: 'Untitled Dealer',
                'company_name' => $state['company_name'] ?: '—',
                'reference_code' => $application->reference_code,
                'completed_date' => $completedAt?->format('M d, Y') ?? '—',
                'edit_url' => route('dnd.dealer-development.edit', $application),
            ],
            'dealerInfo' => [
                'company_name' => $state['company_name'] ?: '—',
                'dealer_name' => $state['dealer_name'] ?: '—',
                'proposed_location' => $state['proposed_location'] ?: '—',
                'facility_classification' => $state['facility_classification'] ?: '—',
                'facility_type' => $state['facility_type'] ?: '—',
                'remarks' => $state['remarks'] ?: '',
            ],
            'documents' => [
                'rows' => $documentsRows,
                'approved_count' => $approvedDocsCount,
                'total_count' => count($documentsRows),
                'badge_label' => "{$approvedDocsCount} / ".count($documentsRows).' Approved',
            ],
            'lease' => [
                'site_address' => $lease['site_address'] ?: '—',
                'lot_area_label' => $this->formatLotArea($lease['lot_area'] ?? ''),
                'city_region_label' => $this->formatCityRegion($lease['city'] ?? '', $lease['region'] ?? ''),
                'badge_label' => $this->buildLeaseBadgeLabel($leaseSchedule['term_short'], $leaseFileCount),
                'schedule_summary' => $leaseSchedule['summary'],
                'schedule_rows' => $leaseSchedule['rows'],
                'files' => $leaseFiles,
            ],
            'project' => [
                'badge_label' => $this->buildProjectBadgeLabel($projectPlan['gateway_acceptance_status'] ?? 'pending', $projectFileCount),
                'project_type_label' => DealerDevelopmentController::projectTypeOptions()[$projectPlan['project_type'] ?? ''] ?? '—',
                'project_dates_label' => $this->formatDateRange(
                    $projectPlan['start_date'] ?? '',
                    $projectPlan['actual_end_date'] ?: ($projectPlan['target_completion_date'] ?? ''),
                ),
                'turnover_date_label' => $this->formatTurnoverDate(
                    $projectPlan['turnover_date'] ?? '',
                    (bool) ($projectPlan['punch_list_resolved'] ?? false),
                ),
                'awarded_contractor' => $this->awardedContractorName($projectPlan['contractors'] ?? []),
                'building_permit_label' => $this->formatPermitLabel(
                    $projectPlan['building_permit_number'] ?? '',
                    $projectPlan['building_permit_date'] ?? '',
                ),
                'occupancy_permit_label' => $this->formatPermitLabel(
                    $projectPlan['occupancy_permit_number'] ?? '',
                    $projectPlan['occupancy_permit_date'] ?? '',
                ),
                'gateway_accepted' => ($projectPlan['gateway_acceptance_status'] ?? 'pending') === 'accepted',
                'gateway_acceptance_label' => ($projectPlan['gateway_acceptance_status'] ?? 'pending') === 'accepted'
                    ? 'Accepted'
                    : 'Pending',
                'files' => $projectFiles,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  Collection<int, SiteFile>  $filesById
     * @param  array<int, array<string, mixed>>  $companyDocs
     * @return array<int, array<string, mixed>>
     */
    private function buildDocumentRows(
        DealerApplication $application,
        array $state,
        $filesById,
        array $companyDocs,
    ): array {
        $docs = $state['documents'];
        $rows = [];

        // 1. Business Plan
        $bpStatus = match ($docs['business_plan']['status'] ?? '') {
            'approved' => 'Approved',
            'submitted' => 'Submitted',
            'revise' => 'For Revision',
            default => 'Pending',
        };
        $rows[] = $this->makeSingleFileDocumentRow(
            title: 'Business Plan',
            statusDate: $this->joinStatusAndDate($bpStatus, $docs['business_plan']['date'] ?? ''),
            fileMeta: $this->siteFileMeta($filesById->get($application->bp_file_id), 'Business Plan', $docs['business_plan']['final_plan_file'] ?? ''),
            isComplete: ($docs['business_plan']['status'] ?? '') === 'approved',
        );

        // 2. Notice of Award
        $noaStatus = ($docs['notice_of_award']['status'] ?? '') === 'received' ? 'Received' : 'Pending Receipt';
        $rows[] = $this->makeSingleFileDocumentRow(
            title: 'Notice of Award',
            statusDate: $this->joinStatusAndDate($noaStatus, $docs['notice_of_award']['date'] ?? ''),
            fileMeta: $this->siteFileMeta($filesById->get($application->noa_file_id), 'Notice of Award', $docs['notice_of_award']['award_file'] ?? ''),
            isComplete: ($docs['notice_of_award']['status'] ?? '') === 'received' && filled($docs['notice_of_award']['award_file'] ?? ''),
        );

        // 3. Secretary Certificate
        $scStatus = in_array($docs['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
            ? 'Signed & notarized'
            : 'Pending';
        $scStatusDate = $this->joinStatusAndDate($scStatus, $docs['secretary_certificate']['date'] ?? '');
        if (filled($application->sec_cert_signatory)) {
            $scStatusDate .= ' ('.$application->sec_cert_signatory.')';
        }
        $rows[] = $this->makeSingleFileDocumentRow(
            title: 'Secretary Certificate',
            statusDate: $scStatusDate,
            fileMeta: $this->siteFileMeta($filesById->get($application->sec_cert_file_id), 'Secretary Certificate', $docs['secretary_certificate']['notarized_file'] ?? ''),
            isComplete: in_array($docs['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
                && filled($docs['secretary_certificate']['notarized_file'] ?? ''),
        );

        // 4. Company Package Documents (SEC Registration, GIS, VAT 2303, Financial Statement)
        $companyDocsByType = collect($companyDocs)->keyBy('type');
        $dispatched = ($docs['other_documents']['dispatched'] ?? '') === 'yes';
        $dispatchedDate = $docs['other_documents']['dispatched_date'] ?? '';

        $orderedCompanyTypes = [
            CorporateDocument::TYPE_SEC_REGISTRATION => 'SEC Registration',
            CorporateDocument::TYPE_GIS => 'General Information Sheet (GIS)',
            CorporateDocument::TYPE_VAT_2303 => 'VAT Registration (BIR Form 2303)',
            CorporateDocument::TYPE_FINANCIAL_STATEMENT => 'Financial Statement',
        ];

        foreach ($orderedCompanyTypes as $type => $label) {
            $corp = $companyDocsByType->get($type);
            $hasCorpFile = is_array($corp) && ! empty($corp['available']);
            $statusLabel = $dispatched
                ? $this->joinStatusAndDate('Dispatched', $dispatchedDate)
                : ($hasCorpFile ? 'On File' : 'Pending');

            if ($dispatched && blank($dispatchedDate) && is_array($corp) && filled($corp['updated_at'] ?? '')) {
                $statusLabel = 'Dispatched · '.$corp['updated_at'];
            }

            $fileMeta = is_array($corp) ? [
                'label' => $label,
                'name' => (string) ($corp['file_name'] ?? ''),
                'mime' => (string) ($corp['mime_type'] ?? ''),
                'size' => $corp['size'] ?? null,
                'version_number' => $corp['version_number'] ?? null,
                'uploaded_at' => $corp['uploaded_at'] ?? null,
                'available' => $hasCorpFile,
                'preview_url' => $hasCorpFile ? (string) ($corp['preview_url'] ?? '') : '',
                'download_url' => $hasCorpFile ? (string) ($corp['download_url'] ?? '') : '',
            ] : null;

            $rows[] = $this->makeSingleFileDocumentRow(
                title: $label,
                statusDate: $statusLabel,
                fileMeta: $fileMeta,
                isComplete: $dispatched && $hasCorpFile,
            );
        }

        // 5. Dealer Agreement
        $daStatus = ($docs['dealer_agreement']['status'] ?? '') === 'executed' ? 'Executed' : 'Pending';
        $rows[] = $this->makeSingleFileDocumentRow(
            title: 'Dealer Agreement',
            statusDate: $this->joinStatusAndDate($daStatus, $docs['dealer_agreement']['date'] ?? ''),
            fileMeta: $this->siteFileMeta($filesById->get($application->da_file_id), 'Dealer Agreement', $docs['dealer_agreement']['executed_file'] ?? ''),
            isComplete: ($docs['dealer_agreement']['status'] ?? '') === 'executed' && filled($docs['dealer_agreement']['executed_file'] ?? ''),
        );

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $fileMeta
     * @return array<string, mixed>
     */
    private function makeSingleFileDocumentRow(string $title, string $statusDate, ?array $fileMeta, bool $isComplete): array
    {
        $files = ($fileMeta && filled($fileMeta['name'])) ? [$fileMeta] : [];

        return [
            'title' => $title,
            'status_date' => $statusDate,
            'display_file' => $fileMeta && filled($fileMeta['name']) ? $fileMeta['name'] : '—',
            'has_file' => $files !== [],
            'can_access' => $fileMeta !== null && ! empty($fileMeta['available']),
            'files' => $files,
            'is_complete' => $isComplete,
        ];
    }

    /**
     * @param  Collection<int, SiteFile>  $filesById
     * @return array<int, array<string, mixed>>
     */
    private function buildLeaseFileRows(DealerApplication $application, $filesById): array
    {
        $lease = $application->site->lease;

        $items = [
            ['title' => 'Lease Contract', 'file_id' => $lease?->lease_contract_file_id],
            ['title' => 'Tax Declaration', 'file_id' => $lease?->tax_declaration_file_id],
            ['title' => 'Real Property Tax Receipt', 'file_id' => $lease?->rpt_file_id],
            ['title' => 'Official Site Plan Blueprint', 'file_id' => $lease?->site_plan_file_id],
        ];

        $rows = [];
        foreach ($items as $item) {
            $meta = $this->siteFileMeta($filesById->get($item['file_id']), $item['title']);
            $files = ($meta && filled($meta['name'])) ? [$meta] : [];
            $rows[] = [
                'title' => $item['title'],
                'display_file' => $meta && filled($meta['name']) ? $meta['name'] : '—',
                'has_file' => $files !== [],
                'can_access' => $meta !== null && ! empty($meta['available']),
                'files' => $files,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $projectPlan
     * @param  Collection<int, SiteFile>  $filesById
     * @return array<int, array<string, mixed>>
     */
    private function buildProjectFileRows(DealerApplication $application, array $projectPlan, $filesById): array
    {
        $plan = $application->site->projectPlan;
        $rows = [];

        // 1. Site Ocular Inspection
        $rows[] = $this->makeProjectFileRow(
            'Site Ocular Inspection',
            array_values(array_filter([
                $this->siteFileMeta($filesById->get($plan?->ocular_inspection_report_file_id), 'Site Ocular Inspection', $projectPlan['ocular_inspection_report_file'] ?? ''),
            ])),
        );

        // 2. Final Architectural Plans
        $rows[] = $this->makeProjectFileRow(
            'Final Architectural Plans',
            array_values(array_filter([
                $this->siteFileMeta($filesById->get($plan?->final_architectural_plan_file_id), 'Final Architectural Plans', $projectPlan['final_architectural_plan_file'] ?? ''),
            ])),
        );

        // 3. Contractor Bid & Comparison (grouped files from contractors + bid comparison)
        $bidFiles = [];
        foreach ($plan?->contractors ?? [] as $contractor) {
            $contractorName = filled($contractor->name) ? $contractor->name : 'Contractor';
            if ($proposal = $this->siteFileMeta($filesById->get($contractor->proposal_file_id), "{$contractorName} — Bid Proposal")) {
                $bidFiles[] = $proposal;
            }
            if ($inspection = $this->siteFileMeta($filesById->get($contractor->inspection_report_file_id), "{$contractorName} — Inspection Report")) {
                $bidFiles[] = $inspection;
            }
        }
        if ($comparison = $this->siteFileMeta($filesById->get($plan?->bid_comparison_file_id), 'Bid Comparison Summary', $projectPlan['bid_comparison_file'] ?? '')) {
            $bidFiles[] = $comparison;
        }
        $rows[] = $this->makeProjectFileRow('Contractor Bid & Comparison', $bidFiles);

        // 4. Building Permit
        $rows[] = $this->makeProjectFileRow(
            'Building Permit',
            array_values(array_filter([
                $this->siteFileMeta($filesById->get($plan?->building_permit_file_id), 'Building Permit', $projectPlan['building_permit_file'] ?? ''),
            ])),
        );

        // 5. Occupancy Permit (shown when uploaded on the completed record)
        $occupancyMeta = $this->siteFileMeta($filesById->get($plan?->occupancy_permit_file_id), 'Occupancy Permit', $projectPlan['occupancy_permit_file'] ?? '');
        if ($occupancyMeta !== null) {
            $rows[] = $this->makeProjectFileRow('Occupancy Permit', [$occupancyMeta]);
        }

        // 6. Engineering Disciplines (grouped files)
        $disciplineFiles = [];
        $disciplineLabels = [];
        $disciplinesMap = $plan?->disciplines ?? [];
        foreach (DealerDevelopmentController::engineeringDisciplines() as $key => $info) {
            $row = $disciplinesMap[$key] ?? [];
            $meta = $this->siteFileMeta($filesById->get($row['plan_file_id'] ?? null), $info['label'].' Plan', $projectPlan['disciplines'][$key]['plan_file'] ?? '');
            if ($meta !== null) {
                $disciplineFiles[] = $meta;
                $disciplineLabels[] = $info['label'];
            }
        }
        $disciplineCount = count($disciplineFiles);
        $disciplineTitle = $disciplineCount > 0
            ? 'Engineering Disciplines ('.$disciplineCount.' '.Str::plural('Plan', $disciplineCount).')'
            : 'Engineering Disciplines';
        $rows[] = $this->makeProjectFileRow(
            $disciplineTitle,
            $disciplineFiles,
            $disciplineLabels !== [] ? implode(', ', $disciplineLabels) : '—',
        );

        // 7. Certificate of Completion
        $rows[] = $this->makeProjectFileRow(
            'Certificate of Completion',
            array_values(array_filter([
                $this->siteFileMeta($filesById->get($plan?->certificate_of_completion_file_id), 'Certificate of Completion', $projectPlan['certificate_of_completion_file'] ?? ''),
            ])),
        );

        foreach ($plan?->soas ?? [] as $index => $statement) {
            $attachments = [];
            foreach (['statement' => 'Statement of Account', 'voucher' => 'Payment Voucher'] as $slot => $label) {
                $file = $filesById->get($statement[$slot.'_id'] ?? null);
                if ($file) {
                    $attachments[] = $this->siteFileMeta($file, $label);
                }
            }
            if ($attachments) {
                $rows[] = $this->makeProjectFileRow('Statement of Account '.($index + 1), $attachments);
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $files
     * @return array<string, mixed>
     */
    private function makeProjectFileRow(string $title, array $files, ?string $customDisplay = null): array
    {
        $displayFile = $customDisplay ?? ($files !== []
            ? implode(', ', array_map(fn (array $f): string => $f['name'], $files))
            : '—');

        $accessibleFiles = array_values(array_filter($files, fn (array $f): bool => ! empty($f['available'])));

        return [
            'title' => $title,
            'display_file' => $displayFile,
            'has_file' => $files !== [],
            'can_access' => $accessibleFiles !== [],
            'files' => $files,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function siteFileMeta(?SiteFile $file, string $label, string $fallbackName = ''): ?array
    {
        if ($file !== null) {
            $available = filled($file->file_path) && Storage::disk('local')->exists($file->file_path);

            return [
                'label' => $label,
                'site_file_id' => $file->id,
                'uploaded_at' => $file->created_at?->toDateString(),
                'name' => $file->original_file_name,
                'mime' => (string) ($file->mime_type ?? ''),
                'size' => (int) ($file->file_size ?? 0),
                'available' => $available,
                'preview_url' => $available ? route('dnd.dealer-development.files.download', $file) : '',
                'download_url' => $available ? route('dnd.dealer-development.files.download', [$file, 'download' => 1]) : '',
            ];
        }

        $trimmed = trim($fallbackName);
        if ($trimmed === '') {
            return null;
        }

        return [
            'label' => $label,
            'name' => $trimmed,
            'mime' => '',
            'size' => 0,
            'available' => false,
            'preview_url' => '',
            'download_url' => '',
        ];
    }

    /**
     * Compute yearly lease rent schedule synced with lease dates, rent, and escalation.
     *
     * @param  array<string, mixed>  $lease
     * @return array{term_short: string, summary: string, rows: array<int, array<string, string>>}
     */
    private function buildRentSchedule(array $lease): array
    {
        $startStr = trim((string) ($lease['start_date'] ?? ''));
        $endStr = trim((string) ($lease['end_date'] ?? ''));
        $monthlyRent = is_numeric($lease['monthly_rent'] ?? null) ? (float) $lease['monthly_rent'] : 0.0;
        $rate = is_numeric($lease['annual_escalation'] ?? null) ? (float) $lease['annual_escalation'] : 0.0;
        $escStartStr = trim((string) ($lease['escalation_start_date'] ?? ''));

        $start = $this->parseDate($startStr);
        $end = $this->parseDate($endStr);

        if (! $start || ! $end || $end->lessThanOrEqualTo($start)) {
            return [
                'term_short' => '',
                'summary' => '',
                'rows' => [],
            ];
        }

        $endExclusive = $end->addDay();
        $totalDays = $start->diffInDays($endExclusive);
        $diff = $start->diff($endExclusive);
        $exactYears = $diff->y + ($diff->m / 12) + ($diff->d / 365.25);
        $roundedYears = max(1, (int) round($exactYears));
        $termShort = $diff->m === 0 && $diff->d <= 5
            ? "{$roundedYears}-Year Term"
            : ($diff->y >= 1 ? "{$roundedYears}-Year Term" : max(1, (int) round($totalDays / 30.4375)).'-Month Term');

        $termSummaryLabel = $diff->y >= 1
            ? $roundedYears.' '.Str::plural('Year', $roundedYears)
            : max(1, (int) round($totalDays / 30.4375)).' '.Str::plural('Month', max(1, (int) round($totalDays / 30.4375)));

        $rateLabel = $this->formatPercent($rate);
        $summaryParts = [
            $start->format('M j, Y').' – '.$end->format('M j, Y'),
            $termSummaryLabel,
        ];
        if ($rate > 0) {
            $summaryParts[] = "{$rateLabel}% annual escalation";
        } else {
            $summaryParts[] = 'No annual escalation';
        }

        $rows = [];
        if ($monthlyRent > 0) {
            $escStart = $this->parseDate($escStartStr);
            if ($escStart && ($escStart->lessThan($start) || $escStart->greaterThan($end))) {
                $escStart = null;
            }
            // If escalation rate > 0 but no explicit escalation_start_date is recorded,
            // default escalation to begin at Year 2 (same convention as standard leases).
            $effectiveEscStart = $escStart ?? ($rate > 0 ? $start->addYear() : null);
            $startsAtLeaseStart = $effectiveEscStart !== null && $effectiveEscStart->equalTo($start);

            $maxYears = 50;
            for ($yearIndex = 0; $yearIndex < $maxYears; $yearIndex++) {
                $periodStart = $start->addMonthsNoOverflow($yearIndex * 12);
                if ($periodStart->greaterThanOrEqualTo($endExclusive)) {
                    break;
                }

                $nextYearStart = $start->addMonthsNoOverflow(($yearIndex + 1) * 12);
                $periodEndExclusive = $nextYearStart->lessThan($endExclusive) ? $nextYearStart : $endExclusive;
                $periodEndInclusive = $periodEndExclusive->subDay();

                $annualTotal = 0.0;
                $segments = [];
                $maxStepInYear = 0;

                for ($monthOffset = 0; $monthOffset < 12; $monthOffset++) {
                    $monthStart = $start->addMonthsNoOverflow($yearIndex * 12 + $monthOffset);
                    if ($monthStart->greaterThanOrEqualTo($periodEndExclusive)) {
                        break;
                    }

                    $monthNext = $start->addMonthsNoOverflow($yearIndex * 12 + $monthOffset + 1);
                    $fullMonthSeconds = max(1, $monthStart->diffInSeconds($monthNext));
                    $coveredEnd = $monthNext->lessThan($periodEndExclusive) ? $monthNext : $periodEndExclusive;
                    $coveredSeconds = max(0, $monthStart->diffInSeconds($coveredEnd));
                    $weight = min(1.0, $coveredSeconds / $fullMonthSeconds);

                    $steps = 0;
                    if ($rate > 0 && $effectiveEscStart !== null && $monthStart->greaterThanOrEqualTo($effectiveEscStart)) {
                        $elapsedYears = (int) $effectiveEscStart->diffInYears($monthStart);
                        $steps = $startsAtLeaseStart ? $elapsedYears : $elapsedYears + 1;
                    }
                    $maxStepInYear = max($maxStepInYear, $steps);

                    $rentForMonth = round($monthlyRent * pow(1 + ($rate / 100), $steps), 2);
                    $annualTotal = round($annualTotal + round($rentForMonth * $weight, 2), 2);

                    $lastIdx = count($segments) - 1;
                    if ($lastIdx >= 0 && $segments[$lastIdx]['rent'] === $rentForMonth) {
                        $segments[$lastIdx]['months'] += $weight;
                    } else {
                        $segments[] = ['rent' => $rentForMonth, 'months' => $weight];
                    }
                }

                $escalationLabel = $maxStepInYear === 0 || $rate <= 0
                    ? 'Base'
                    : "+{$rateLabel}%";

                $monthlyLabel = count($segments) > 1
                    ? $this->formatPeso($segments[0]['rent']).' → '.$this->formatPeso($segments[count($segments) - 1]['rent'])
                    : $this->formatPeso($segments[0]['rent'] ?? $monthlyRent);

                $rows[] = [
                    'year' => 'Year '.($yearIndex + 1),
                    'period' => $periodStart->format('M j, Y').' – '.$periodEndInclusive->format('M j, Y'),
                    'escalation' => $escalationLabel,
                    'monthly_rent' => $monthlyLabel,
                    'annual_rent' => $this->formatPeso($annualTotal),
                ];
            }
        }

        return [
            'term_short' => $termShort,
            'summary' => implode(' · ', $summaryParts),
            'rows' => $rows,
        ];
    }

    private function buildLeaseBadgeLabel(string $termShort, int $fileCount): string
    {
        $filesPart = $fileCount.' '.Str::plural('File', $fileCount);

        return $termShort !== '' ? "{$termShort} · {$filesPart}" : $filesPart;
    }

    private function buildProjectBadgeLabel(string $acceptanceStatus, int $fileCount): string
    {
        $statusLabel = $acceptanceStatus === 'accepted' ? 'Accepted' : 'Pending';
        $filesPart = $fileCount.' '.Str::plural('File', $fileCount);

        return "{$statusLabel} · {$filesPart}";
    }

    /**
     * @param  array<int, array<string, mixed>>  $contractors
     */
    private function awardedContractorName(array $contractors): string
    {
        foreach ($contractors as $contractor) {
            if (($contractor['awarded'] ?? 'no') === 'yes' && filled($contractor['name'] ?? '')) {
                return (string) $contractor['name'];
            }
        }

        foreach ($contractors as $contractor) {
            if (filled($contractor['name'] ?? '')) {
                return (string) $contractor['name'];
            }
        }

        return '—';
    }

    private function formatLotArea(string $lotArea): string
    {
        if (! is_numeric($lotArea) || (float) $lotArea <= 0) {
            return '—';
        }

        $value = (float) $lotArea;
        $decimals = floor($value) === $value ? 0 : 2;

        return number_format($value, $decimals).' sqm';
    }

    private function formatCityRegion(string $city, string $region): string
    {
        $parts = array_values(array_filter([trim($city), trim($region)], fn (string $v): bool => $v !== ''));

        return $parts !== [] ? implode(', ', $parts) : '—';
    }

    private function formatDateRange(string $startStr, string $endStr): string
    {
        $start = $this->parseDate($startStr);
        $end = $this->parseDate($endStr);

        if ($start && $end) {
            return $start->format('M j, Y').' – '.$end->format('M j, Y');
        }
        if ($start) {
            return $start->format('M j, Y');
        }
        if ($end) {
            return $end->format('M j, Y');
        }

        return '—';
    }

    private function formatTurnoverDate(string $turnoverStr, bool $punchListResolved): string
    {
        $date = $this->parseDate($turnoverStr);
        if (! $date) {
            return '—';
        }

        return $date->format('M j, Y').($punchListResolved ? ' (Punch list resolved)' : '');
    }

    private function formatPermitLabel(string $number, string $dateStr): string
    {
        $trimmed = trim($number);
        $date = $this->parseDate($dateStr);

        if ($trimmed === '' && ! $date) {
            return '—';
        }
        if ($trimmed !== '' && $date) {
            return "{$trimmed} ({$date->format('M j, Y')})";
        }

        return $trimmed !== '' ? $trimmed : $date->format('M j, Y');
    }

    private function joinStatusAndDate(string $status, string $dateStr): string
    {
        $date = $this->parseDate($dateStr);

        return $date ? "{$status} · {$date->format('M d, Y')}" : $status;
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        $trimmed = trim($value);
        if ($trimmed === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatPeso(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }

    private function formatPercent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');
    }
}
