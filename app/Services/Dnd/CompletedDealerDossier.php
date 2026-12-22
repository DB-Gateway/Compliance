<?php

namespace App\Services\Dnd;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteProjectPlan;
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
     * Build the read-only dossier from the saved dealer application.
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
        $filesById = $site->evidenceFiles()->keyBy('id');
        $companyDocs = $this->persistence->corporateDocumentsForApplicant($site->company, $site);
        $dispatchHistory = $this->persistence->dispatchHistoryForDisplay($application);

        $documentsData = $this->buildDocumentsSection($application, $state, $filesById, $companyDocs);
        $documentsRows = $documentsData['rows'];
        $approvedDocsCount = count(array_filter($documentsRows, fn (array $row): bool => $row['is_complete']));
        $dealerApprovedCount = count(array_filter($documentsData['dealer_rows'], fn (array $row): bool => $row['is_complete']));
        $dealerTotalCount = count($documentsData['dealer_rows']);

        $lease = $state['lease'];
        $leaseSchedule = $this->buildRentSchedule($lease);
        $leaseFiles = $this->buildLeaseFileRows($application, $filesById);
        $leaseFileCount = count(array_filter($leaseFiles, fn (array $row): bool => $row['has_file']));

        $projectPlan = $state['project_plan'];
        $completionCertificate = $this->buildCompletionCertificateRow($application, $projectPlan, $filesById);
        $projectFiles = $this->buildProjectFileRows($application, $projectPlan, $filesById);
        $projectFileCount = array_sum(array_map(fn (array $row): int => count($row['files']), $projectFiles));
        $today = CarbonImmutable::createFromFormat('!Y-m-d', now($timezone)->toDateString(), 'UTC');
        $projectContractors = $this->buildProjectContractors($application, $projectPlan, $filesById);
        $projectSoas = $this->buildProjectSoas($application, $filesById, $projectContractors['bid_award']['total_contract_cost']);

        $completedAt = $application->updated_at?->timezone($timezone);

        return [
            'pageTitle' => ($state['dealer_name'] ?: 'Completed Dealer').' — Dealer Development',
            'header' => [
                'dealer_name' => $state['dealer_name'] ?: 'Untitled Dealer',
                'company_name' => $state['company_name'] ?: '—',
                'reference_code' => $application->reference_code,
                'completed_date' => $completedAt?->format('F j, Y') ?? '—',
                'edit_url' => route('dnd.dealer-development.edit', $application),
            ],
            'dealerInfo' => [
                'company_name' => $state['company_name'] ?: '—',
                'dealer_name' => $state['dealer_name'] ?: '—',
                'property_tenure' => $site->property_tenure === Site::TENURE_OWNED ? 'Owned' : 'Lease',
                'facility_classification' => $state['facility_classification'] ?: '—',
                'facility_type' => $state['facility_type'] ?: '—',
                'facility_hub' => $state['facility_hub'],
                'remarks' => $state['remarks'] ?: '',
            ],
            'documents' => [
                'rows' => $documentsRows,
                'dealer_rows' => $documentsData['dealer_rows'],
                'corporate_rows' => $documentsData['corporate_rows'],
                'additional_rows' => $documentsData['additional_rows'],
                'dispatched' => $documentsData['dispatched'],
                'dispatch_label' => $documentsData['dispatch_label'],
                'dispatch_history' => $dispatchHistory,
                'dispatch_without_versions' => $this->persistence->dispatchWithoutVersions($application, $dispatchHistory),
                'approved_count' => $approvedDocsCount,
                'total_count' => count($documentsRows),
                'badge_label' => "{$approvedDocsCount} / ".count($documentsRows).' Completed',
                'dealer_badge_label' => "{$dealerApprovedCount} / {$dealerTotalCount} Approved",
            ],
            'lease' => [
                'owned' => $site->property_tenure === Site::TENURE_OWNED,
                'site_address' => $lease['site_address'] ?: '—',
                'lot_area_label' => $this->formatLotArea($lease['lot_area'] ?? ''),
                'city_region_label' => $this->formatCityRegion($lease['city'] ?? '', $lease['region'] ?? ''),
                'badge_label' => $this->buildLeaseBadgeLabel($leaseSchedule['term_short'], $leaseFileCount),
                'start_date' => (string) ($lease['start_date'] ?? ''),
                'end_date' => (string) ($lease['end_date'] ?? ''),
                'pretermination_date' => (string) ($lease['pretermination_date'] ?? ''),
                'pretermination_date_label' => $this->formatSingleDate((string) ($lease['pretermination_date'] ?? '')),
                'applicable_end_date' => $lease['applicable_end_date'] ?? $lease['end_date'] ?? '',
                'monthly_rent' => (string) ($lease['monthly_rent'] ?? ''),
                'annual_escalation' => (string) ($lease['annual_escalation'] ?? ''),
                'escalation_start_date' => (string) ($lease['escalation_start_date'] ?? ''),
                'start_date_label' => $this->formatSingleDate((string) ($lease['start_date'] ?? '')) ?: '—',
                'end_date_label' => $this->formatSingleDate((string) ($lease['end_date'] ?? '')) ?: '—',
                'monthly_rent_label' => is_numeric($lease['monthly_rent'] ?? null)
                    ? $this->formatPeso((float) $lease['monthly_rent'])
                    : '—',
                'annual_escalation_label' => is_numeric($lease['annual_escalation'] ?? null)
                    ? $this->formatPercent((float) $lease['annual_escalation']).'%'
                    : '—',
                'escalation_start_date_label' => $this->formatSingleDate((string) ($lease['escalation_start_date'] ?? '')) ?: '—',
                'today_date' => now($timezone)->toDateString(),
                'schedule_summary' => $leaseSchedule['summary'],
                'schedule_rows' => $leaseSchedule['rows'],
                'files' => $leaseFiles,
                'prior_terms' => $this->persistence->leaseTermsHistory($application),
            ],
            'project' => [
                'badge_label' => $this->buildProjectBadgeLabel($projectPlan['gateway_acceptance_status'] ?? 'pending', $completionCertificate['can_access'], $projectFileCount),
                'project_type_label' => DealerDevelopmentController::projectTypeOptions()[$projectPlan['project_type'] ?? ''] ?? '—',
                'project_dates_label' => $this->formatDateRange(
                    $projectPlan['start_date'] ?? '',
                    $projectPlan['actual_end_date'] ?: ($projectPlan['revised_target_date'] ?: ($projectPlan['target_completion_date'] ?? '')),
                ),
                'project_date_status' => $this->buildProjectDateStatus($projectPlan, $today),
                'turnover_date_label' => $this->formatTurnoverDate(
                    $projectPlan['turnover_date'] ?? '',
                    (bool) ($projectPlan['punch_list_resolved'] ?? false),
                ),
                'punch_list_resolved' => (bool) ($projectPlan['punch_list_resolved'] ?? false),
                'awarded_contractor' => $projectContractors['bid_award']['contractor_name'],
                'building_permit_label' => $this->formatPermitLabel(
                    $projectPlan['building_permit_number'] ?? '',
                    $projectPlan['building_permit_date'] ?? '',
                ),
                'occupancy_permit_label' => $this->formatPermitLabel(
                    $projectPlan['occupancy_permit_number'] ?? '',
                    $projectPlan['occupancy_permit_date'] ?? '',
                ),
                'gateway_accepted' => ($projectPlan['gateway_acceptance_status'] ?? 'pending') === 'accepted',
                'permits' => $this->buildProjectPermitRows($application, $projectPlan, $filesById, $today),
                'soas' => $projectSoas['rows'],
                'soa_totals' => $projectSoas['totals'],
                'contractors' => $projectContractors['rows'],
                'bid_award' => $projectContractors['bid_award'],
                'bid_comparison_file' => $projectContractors['bid_comparison_file'],
                'engineering_plans' => $this->buildEngineeringPlanRows($application, $projectPlan, $filesById),
                'completion_certificate' => $completionCertificate,
                'files' => $projectFiles,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function forPermits(Site $site, DealerApplication $application): array
    {
        $application->setRelation('site', $site);

        return $this->permitDossierValues($this->build($application), $site);
    }

    private function permitDossierValues(array $values, Site $site): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->permitDossierValues($value, $site);
            } elseif ($value === '—') {
                $values[$key] = 'Pending';
            }
        }

        if (isset($values['site_file_id']) && ($values['available'] ?? false)) {
            $parameters = [$site, $values['site_file_id']];
            $values['preview_url'] = route('permits-licenses.sites.files.download', $parameters + ['preview' => 1]);
            $values['download_url'] = route('permits-licenses.sites.files.download', $parameters);
        }
        if (isset($values['display_file']) && ($values['can_access'] ?? true) === false && ! ($values['is_na'] ?? false)) {
            $values['display_file'] = 'Pending';
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  Collection<int, SiteFile>  $filesById
     * @param  array<int, array<string, mixed>>  $companyDocs
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     dealer_rows: array<int, array<string, mixed>>,
     *     corporate_rows: array<int, array<string, mixed>>,
     *     additional_rows: array<int, array<string, mixed>>,
     *     dispatched: bool,
     *     dispatch_label: string
     * }
     */
    private function buildDocumentsSection(
        DealerApplication $application,
        array $state,
        $filesById,
        array $companyDocs,
    ): array {
        $docs = $state['documents'];
        $dealerRows = [];
        $corporateRows = [];

        // Part A. Business Plan
        $bpStatus = match ($docs['business_plan']['status'] ?? '') {
            'approved' => 'Approved',
            'submitted' => 'Submitted',
            'revise' => 'For Revision',
            default => 'Pending',
        };
        $bpDate = $this->formatSingleDate($docs['business_plan']['date'] ?? '');
        $dealerRows[] = $this->makeSingleFileDocumentRow(
            title: 'Business Plan',
            statusDate: $this->joinStatusAndDate($bpStatus, $docs['business_plan']['date'] ?? ''),
            fileMeta: $this->siteFileMeta($filesById->get($application->bp_file_id), 'Business Plan', $docs['business_plan']['final_plan_file'] ?? ''),
            isComplete: ($docs['business_plan']['status'] ?? '') === 'approved',
            part: 'Part A',
            statusLabel: $bpStatus,
            dateLabel: $bpDate,
        );

        // Part B. Notice of Award
        $hasAward = filled($docs['notice_of_award']['award_file'] ?? '');
        $noaStatus = $hasAward ? 'Signed and Notarized' : 'Pending';
        $noaDate = $this->formatSingleDate($docs['notice_of_award']['date'] ?? '');
        $dealerRows[] = $this->makeSingleFileDocumentRow(
            title: 'Notice of Award',
            statusDate: $this->joinStatusAndDate($noaStatus, $docs['notice_of_award']['date'] ?? ''),
            fileMeta: $this->siteFileMeta($filesById->get($application->noa_file_id), 'Notice of Award', $docs['notice_of_award']['award_file'] ?? ''),
            isComplete: $hasAward,
            part: 'Part B',
            statusLabel: $noaStatus,
            dateLabel: $noaDate,
        );

        // Part C. Secretary Certificate
        $scStatus = in_array($docs['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
            ? 'Signed & Notarized'
            : 'Pending';
        $scDate = $this->formatSingleDate($docs['secretary_certificate']['date'] ?? '');
        $scSignatory = trim((string) ($application->sec_cert_signatory ?? ''));
        $scStatusDate = $this->joinStatusAndDate($scStatus, $docs['secretary_certificate']['date'] ?? '');
        if ($scSignatory !== '') {
            $scStatusDate .= ' ('.$scSignatory.')';
        }
        $dealerRows[] = $this->makeSingleFileDocumentRow(
            title: 'Secretary Certificate',
            statusDate: $scStatusDate,
            fileMeta: $this->siteFileMeta($filesById->get($application->sec_cert_file_id), 'Secretary Certificate', $docs['secretary_certificate']['notarized_file'] ?? ''),
            isComplete: in_array($docs['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
                && filled($docs['secretary_certificate']['notarized_file'] ?? ''),
            part: 'Part C',
            statusLabel: $scStatus,
            dateLabel: $scDate,
            signatory: $scSignatory,
        );

        // Dealer Agreement
        $daStatus = ($docs['dealer_agreement']['status'] ?? '') === 'executed' ? 'Signed and Notarized' : 'Pending';
        $daDate = $this->formatSingleDate($docs['dealer_agreement']['date'] ?? '');
        $dealerRows[] = $this->makeSingleFileDocumentRow(
            title: 'Dealer Agreement',
            statusDate: $this->joinStatusAndDate($daStatus, $docs['dealer_agreement']['date'] ?? ''),
            fileMeta: $this->siteFileMeta($filesById->get($application->da_file_id), 'Dealer Agreement', $docs['dealer_agreement']['executed_file'] ?? ''),
            isComplete: ($docs['dealer_agreement']['status'] ?? '') === 'executed' && filled($docs['dealer_agreement']['executed_file'] ?? ''),
            part: 'Part D',
            statusLabel: $daStatus,
            dateLabel: $daDate,
        );

        // Company documents and distributor submission
        $companyDocsByType = collect($companyDocs)->keyBy('type');
        $dispatched = ($docs['other_documents']['dispatched'] ?? '') === 'yes';
        $dispatchedDate = $docs['other_documents']['dispatched_date'] ?? '';
        $dispatchLabel = $dispatched
            ? $this->joinStatusAndDate('Dispatched to Distributor', $dispatchedDate)
            : 'Pending Dispatch';

        $orderedCompanyTypes = [
            CorporateDocument::TYPE_FINANCIAL_STATEMENT => 'Financial Statement',
            CorporateDocument::TYPE_VAT_2303 => 'VAT Registration (2303)',
            CorporateDocument::TYPE_SEC_REGISTRATION => 'SEC Registration',
            CorporateDocument::TYPE_GIS => 'General Information Sheet',
        ];

        foreach ($orderedCompanyTypes as $type => $label) {
            $corp = $companyDocsByType->get($type);
            $hasCorpFile = is_array($corp) && ! empty($corp['available']);
            $statusLabel = $hasCorpFile ? 'On File' : 'Pending';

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

            $corporateRows[] = $this->makeSingleFileDocumentRow(
                title: $label,
                statusDate: $statusLabel,
                fileMeta: $fileMeta,
                isComplete: $hasCorpFile,
                statusLabel: $hasCorpFile ? 'Completed' : 'Pending',
                dateLabel: (string) ($corp['updated_at'] ?? ''),
            ) + [
                'type' => $type,
                'owner' => isset(CorporateDocument::BIR_TYPES[$type]) ? 'BIR' : 'Permits & Licenses',
                'id' => $corp['id'] ?? null,
            ];
        }

        $additionalRows = [];
        foreach ($application->additional_documents ?? [] as $document) {
            $file = $this->siteFileMeta($filesById->get($document['file_id'] ?? null), $document['name']);
            $additionalRows[] = $this->makeSingleFileDocumentRow(
                title: $document['name'],
                statusDate: '',
                fileMeta: $file,
                isComplete: (bool) ($file['available'] ?? false),
            ) + [
                'validity' => $this->formatSingleDate($document['validity'] ?? ''),
                'document_number' => $document['document_number'] ?? '',
            ];
        }

        return [
            'rows' => array_merge($dealerRows, $corporateRows),
            'dealer_rows' => $dealerRows,
            'corporate_rows' => $corporateRows,
            'additional_rows' => $additionalRows,
            'dispatched' => $dispatched,
            'dispatch_label' => $dispatchLabel,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $fileMeta
     * @return array<string, mixed>
     */
    private function makeSingleFileDocumentRow(
        string $title,
        string $statusDate,
        ?array $fileMeta,
        bool $isComplete,
        string $part = '',
        string $statusLabel = '',
        string $dateLabel = '',
        string $signatory = '',
    ): array {
        $files = ($fileMeta && filled($fileMeta['name'])) ? [$fileMeta] : [];

        return [
            'part' => $part,
            'title' => $title,
            'status_label' => $statusLabel !== '' ? $statusLabel : $statusDate,
            'date_label' => $dateLabel,
            'signatory' => $signatory,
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
            ['title' => 'Tax Declaration', 'file_id' => $lease?->tax_declaration_file_id],
            ['title' => 'Real Property Tax Receipt', 'file_id' => $lease?->rpt_file_id],
        ];
        if ($application->site->property_tenure !== Site::TENURE_OWNED) {
            array_unshift($items, ['title' => 'Lease Contract', 'file_id' => $lease?->lease_contract_file_id]);
        }
        if ($lease?->site_plan_file_id) {
            $items[] = ['title' => 'Site Plan', 'file_id' => $lease->site_plan_file_id];
        }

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
            if ($comparison = $this->siteFileMeta($filesById->get($contractor->bid_comparison_file_id), "{$contractorName} — Bid Comparison")) {
                $bidFiles[] = $comparison;
            }
            if ($inspection = $this->siteFileMeta($filesById->get($contractor->inspection_report_file_id), "{$contractorName} — Inspection Report")) {
                $bidFiles[] = $inspection;
            }
        }
        if ($comparison = $this->siteFileMeta($filesById->get($plan?->bid_comparison_file_id), 'Bid Comparison Report', $projectPlan['bid_comparison_file'] ?? '')) {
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

        foreach ($plan?->soas ?? [] as $index => $soa) {
            $files = array_filter([
                $this->siteFileMeta($filesById->get($soa['statement_id'] ?? null), 'SOA File'),
                $this->siteFileMeta($filesById->get($soa['voucher_id'] ?? null), 'CV'),
            ]);
            if ($files !== []) {
                $rows[] = $this->makeProjectFileRow('SOA '.($index + 1), array_values($files));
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
            $available = filled($file->file_path) && Storage::disk('local')->fileExists($file->file_path);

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
        $endStr = trim((string) ($lease['applicable_end_date'] ?? $lease['end_date'] ?? ''));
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
            $start->format('F j, Y').' – '.$end->format('F j, Y'),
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
            if ($escStart && $escStart->lessThan($start)) {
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
                    'period' => $periodStart->format('F j, Y').' – '.$periodEndInclusive->format('F j, Y'),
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

    private function buildProjectBadgeLabel(string $acceptanceStatus, bool $hasCertificate, int $fileCount): string
    {
        $statusLabel = match (true) {
            $acceptanceStatus === 'accepted' => 'Accepted',
            $hasCertificate => 'Certificate on file',
            default => 'Pending',
        };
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

    /**
     * @param  array<string, mixed>  $projectPlan
     * @return array{label: string, tone: string}
     */
    private function buildProjectDateStatus(array $projectPlan, CarbonImmutable $today): array
    {
        if (filled($projectPlan['actual_end_date'] ?? '') || ($projectPlan['project_status'] ?? '') === 'completed') {
            return ['label' => 'Completed', 'tone' => 'complete'];
        }

        $target = $this->parseDate((string) (($projectPlan['revised_target_date'] ?? '') ?: ($projectPlan['target_completion_date'] ?? '')));
        if (! $target) {
            return ['label' => 'Pending', 'tone' => 'pending'];
        }

        if ($target->lessThan($today)) {
            return ['label' => 'Expired', 'tone' => 'expired'];
        }

        if ($target->lessThanOrEqualTo($today->addMonthsNoOverflow(2))) {
            return ['label' => 'Expiring Soon', 'tone' => 'warning'];
        }

        return ['label' => 'Valid', 'tone' => 'complete'];
    }

    /**
     * @return array{label: string, tone: string, remaining_label: string}
     */
    private function buildExpiryStatus(string $dateStr, CarbonImmutable $today): array
    {
        $expiry = $this->parseDate($dateStr);
        if (! $expiry) {
            return ['label' => 'Pending', 'tone' => 'pending', 'remaining_label' => ''];
        }

        if ($expiry->lessThan($today)) {
            $daysPast = (int) $expiry->diffInDays($today);
            $diff = $expiry->diff($today);
            $ago = $diff->y > 0
                ? $diff->y.' '.Str::plural('year', $diff->y).($diff->m > 0 ? ', '.$diff->m.' '.Str::plural('month', $diff->m) : '').' ago'
                : ($diff->m > 0
                    ? $diff->m.' '.Str::plural('month', $diff->m).($diff->d > 0 ? ', '.$diff->d.' '.Str::plural('day', $diff->d) : '').' ago'
                    : $daysPast.' '.Str::plural('day', $daysPast).' ago');

            return [
                'label' => 'Expired',
                'tone' => 'expired',
                'remaining_label' => 'Expired '.$ago,
            ];
        }

        $daysLeft = (int) $today->diffInDays($expiry);
        $diff = $today->diff($expiry);
        if ($daysLeft === 0) {
            $remaining = 'Expires today';
        } elseif ($diff->y > 0) {
            $remaining = $diff->y.' '.Str::plural('year', $diff->y)
                .($diff->m > 0 ? ', '.$diff->m.' '.Str::plural('month', $diff->m) : '')
                .' left';
        } elseif ($diff->m > 0) {
            $remaining = $diff->m.' '.Str::plural('month', $diff->m)
                .($diff->d > 0 ? ', '.$diff->d.' '.Str::plural('day', $diff->d) : '')
                .' left';
        } else {
            $remaining = $daysLeft.' '.Str::plural('day', $daysLeft).' left';
        }

        if ($expiry->lessThanOrEqualTo($today->addMonthsNoOverflow(2))) {
            return [
                'label' => 'Expiring Soon',
                'tone' => 'warning',
                'remaining_label' => $remaining,
            ];
        }

        return [
            'label' => 'Valid',
            'tone' => 'complete',
            'remaining_label' => $remaining,
        ];
    }

    /**
     * @param  array<string, mixed>  $projectPlan
     * @param  Collection<int, SiteFile>  $filesById
     * @return array<int, array<string, mixed>>
     */
    private function buildProjectPermitRows(
        DealerApplication $application,
        array $projectPlan,
        $filesById,
        CarbonImmutable $today,
    ): array {
        $plan = $application->site->projectPlan;

        $specs = [
            [
                'title' => 'Building Permit',
                'number' => trim((string) ($projectPlan['building_permit_number'] ?? '')),
                'date' => (string) ($projectPlan['building_permit_date'] ?? ''),
                'file_id' => $plan?->building_permit_file_id,
                'fallback_file' => (string) ($projectPlan['building_permit_file'] ?? ''),
            ],
            [
                'title' => 'Occupancy Permit',
                'number' => trim((string) ($projectPlan['occupancy_permit_number'] ?? '')),
                'date' => (string) ($projectPlan['occupancy_permit_date'] ?? ''),
                'file_id' => $plan?->occupancy_permit_file_id,
                'fallback_file' => (string) ($projectPlan['occupancy_permit_file'] ?? ''),
            ],
        ];

        $rows = [];
        foreach ($specs as $spec) {
            $meta = $this->siteFileMeta($filesById->get($spec['file_id']), $spec['title'], $spec['fallback_file']);
            $files = $meta !== null ? [$meta] : [];
            $rows[] = [
                'title' => $spec['title'],
                'display_file' => $meta && filled($meta['name']) ? $meta['name'] : '—',
                'permit_number' => $spec['number'] !== '' ? $spec['number'] : '—',
                'expiry_date_label' => $this->formatSingleDate($spec['date']) ?: '—',
                'status' => $this->buildExpiryStatus($spec['date'], $today),
                'has_file' => $files !== [],
                'can_access' => $meta !== null && ! empty($meta['available']),
                'files' => $files,
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, SiteFile>  $filesById
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>}
     */
    private function buildProjectSoas(DealerApplication $application, $filesById, ?string $contractCost): array
    {
        $plan = $application->site->projectPlan;
        $rows = [];
        $totalBilled = 0;
        $totalPaid = 0;
        $contractCents = $contractCost !== null ? (int) round((float) $contractCost * 100) : null;

        foreach ($plan?->soas ?? [] as $index => $soa) {
            $amount = is_numeric($soa['amount'] ?? null) ? (int) round((float) $soa['amount'] * 100) : 0;
            $paid = is_numeric($soa['paid'] ?? null) ? (int) round((float) $soa['paid'] * 100) : 0;
            $totalBilled += $amount;
            $totalPaid += $paid;

            $rows[] = [
                'label' => 'SOA '.($index + 1),
                'date_label' => $this->formatSingleDate((string) ($soa['date'] ?? '')) ?: '—',
                'amount_label' => $this->formatPeso($amount / 100),
                'paid_label' => $this->formatPeso($paid / 100),
                'outstanding_label' => $this->formatPeso(($amount - $paid) / 100),
                'statement' => $this->siteFileMeta($filesById->get($soa['statement_id'] ?? null), 'SOA '.($index + 1).' — SOA File'),
                'voucher' => $this->siteFileMeta($filesById->get($soa['voucher_id'] ?? null), 'SOA '.($index + 1).' — CV', (string) ($soa['voucher_name'] ?? '')),
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'billed_label' => $this->formatPeso($totalBilled / 100),
                'paid_label' => $this->formatPeso($totalPaid / 100),
                'outstanding_label' => $this->formatPeso(($totalBilled - $totalPaid) / 100),
                'unbilled_label' => $contractCents === null ? '—' : $this->formatPeso(($contractCents - $totalBilled) / 100),
                'remaining_label' => $contractCents === null ? '—' : $this->formatPeso(($contractCents - $totalPaid) / 100),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $projectPlan
     * @param  Collection<int, SiteFile>  $filesById
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     bid_award: array{contractor_name: string, total_contract_cost: ?string, total_contract_cost_label: string, retention_percentage: ?string, retention_amount: ?string},
     *     bid_comparison_file: array<string, mixed>|null
     * }
     */
    private function buildProjectContractors(DealerApplication $application, array $projectPlan, $filesById): array
    {
        $plan = $application->site->projectPlan;
        $rows = [];
        $awardedName = '—';
        $contractCost = null;

        foreach ($plan?->contractors ?? [] as $contractor) {
            $name = trim((string) ($contractor->name ?? ''));
            $displayName = $name !== '' ? $name : 'Contractor';
            $isAwarded = (bool) $contractor->awarded;

            if ($isAwarded) {
                $awardedName = $displayName;
                $contractCost = $contractor->total_contract_cost;
            }

            $rows[] = [
                'name' => $displayName,
                'awarded' => $isAwarded,
                'inspection_file' => $this->siteFileMeta($filesById->get($contractor->inspection_report_file_id), "{$displayName} — Site Ocular Report"),
                'proposal_file' => $this->siteFileMeta($filesById->get($contractor->proposal_file_id), "{$displayName} — Bid Proposal"),
                'comparison_file' => $this->siteFileMeta($filesById->get($contractor->bid_comparison_file_id), "{$displayName} — Bid Comparison"),
            ];
        }

        $percentage = $projectPlan['retention_percentage'] ?? '';
        $retentionCents = null;
        if ($percentage !== '' && $contractCost !== null) {
            $costCents = (int) round((float) $contractCost * 100);
            $retentionCents = SiteProjectPlan::retentionCents($costCents, $percentage);
        }

        $bidComparisonFile = $this->siteFileMeta(
            $filesById->get($plan?->bid_comparison_file_id),
            'Bid Comparison Report',
            (string) ($projectPlan['bid_comparison_file'] ?? ''),
        );

        return [
            'rows' => $rows,
            'bid_award' => [
                'contractor_name' => $awardedName,
                'retention_percentage' => $percentage === '' ? null : $this->formatPercent((float) $percentage).'%',
                'retention_amount' => $retentionCents === null ? null : $this->formatPeso($retentionCents / 100),
                'total_contract_cost' => $contractCost,
                'total_contract_cost_label' => $contractCost === null ? '—' : $this->formatPeso((float) $contractCost),
            ],
            'bid_comparison_file' => $bidComparisonFile,
        ];
    }

    /**
     * @param  array<string, mixed>  $projectPlan
     * @param  Collection<int, SiteFile>  $filesById
     * @return array<int, array<string, mixed>>
     */
    private function buildEngineeringPlanRows(DealerApplication $application, array $projectPlan, $filesById): array
    {
        $plan = $application->site->projectPlan;
        $rows = [];

        $ocularMeta = $this->siteFileMeta(
            $filesById->get($plan?->ocular_inspection_report_file_id),
            'Site Ocular by Gateway / Architect',
            (string) ($projectPlan['ocular_inspection_report_file'] ?? ''),
        );
        $rows[] = $this->makePlanDocumentRow(
            title: 'Site Ocular by Gateway / Architect',
            fileMeta: $ocularMeta,
            statusLabel: $ocularMeta !== null ? 'On File' : 'Pending',
            isComplete: $ocularMeta !== null && ! empty($ocularMeta['available']),
            isNa: false,
        );

        $archMeta = $this->siteFileMeta(
            $filesById->get($plan?->final_architectural_plan_file_id),
            'Architectural Plans',
            (string) ($projectPlan['final_architectural_plan_file'] ?? ''),
        );
        $rows[] = $this->makePlanDocumentRow(
            title: 'Architectural Plans',
            fileMeta: $archMeta,
            statusLabel: $archMeta !== null ? 'On File' : 'Pending',
            isComplete: $archMeta !== null && ! empty($archMeta['available']),
            isNa: false,
        );

        $disciplinesMap = $plan?->disciplines ?? [];
        foreach (DealerDevelopmentController::engineeringDisciplines() as $key => $info) {
            $discipline = $disciplinesMap[$key] ?? [];
            $status = (string) ($discipline['status'] ?? ($projectPlan['disciplines'][$key]['status'] ?? ''));
            $isNa = $status === 'not_applicable';
            $meta = $this->siteFileMeta(
                $filesById->get($discipline['plan_file_id'] ?? null),
                $info['label'].' Plan',
                (string) ($projectPlan['disciplines'][$key]['plan_file'] ?? ''),
            );

            $rows[] = $this->makePlanDocumentRow(
                title: $info['label'].' Plan',
                fileMeta: $meta,
                statusLabel: $isNa ? 'Not Applicable' : ($meta !== null ? 'On File' : 'Pending'),
                isComplete: $isNa || ($meta !== null && ! empty($meta['available'])),
                isNa: $isNa,
            );
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $fileMeta
     * @return array<string, mixed>
     */
    private function makePlanDocumentRow(
        string $title,
        ?array $fileMeta,
        string $statusLabel,
        bool $isComplete,
        bool $isNa,
    ): array {
        $files = ($fileMeta && filled($fileMeta['name'])) ? [$fileMeta] : [];

        return [
            'title' => $title,
            'status_label' => $statusLabel,
            'is_complete' => $isComplete,
            'is_na' => $isNa,
            'display_file' => $fileMeta && filled($fileMeta['name']) ? $fileMeta['name'] : ($isNa ? 'Not applicable' : '—'),
            'has_file' => $files !== [],
            'can_access' => $fileMeta !== null && ! empty($fileMeta['available']),
            'files' => $files,
        ];
    }

    /**
     * @param  array<string, mixed>  $projectPlan
     * @param  Collection<int, SiteFile>  $filesById
     * @return array<string, mixed>
     */
    private function buildCompletionCertificateRow(DealerApplication $application, array $projectPlan, $filesById): array
    {
        $plan = $application->site->projectPlan;
        $meta = $this->siteFileMeta(
            $filesById->get($plan?->certificate_of_completion_file_id),
            'Certificate of Completion',
            (string) ($projectPlan['certificate_of_completion_file'] ?? ''),
        );
        $files = $meta !== null ? [$meta] : [];

        return [
            'title' => 'Certificate of Completion',
            'display_file' => $meta && filled($meta['name']) ? $meta['name'] : '—',
            'has_file' => $files !== [],
            'can_access' => $meta !== null && ! empty($meta['available']),
            'files' => $files,
        ];
    }

    private function formatDateRange(string $startStr, string $endStr): string
    {
        $start = $this->parseDate($startStr);
        $end = $this->parseDate($endStr);

        if ($start && $end) {
            return $start->format('F j, Y').' – '.$end->format('F j, Y');
        }
        if ($start) {
            return $start->format('F j, Y');
        }
        if ($end) {
            return $end->format('F j, Y');
        }

        return '—';
    }

    private function formatTurnoverDate(string $turnoverStr, bool $punchListResolved): string
    {
        $date = $this->parseDate($turnoverStr);
        if (! $date) {
            return '—';
        }

        return $date->format('F j, Y').($punchListResolved ? ' (Punch list resolved)' : '');
    }

    private function formatPermitLabel(string $number, string $dateStr): string
    {
        $trimmed = trim($number);
        $date = $this->parseDate($dateStr);

        if ($trimmed === '' && ! $date) {
            return '—';
        }
        if ($trimmed !== '' && $date) {
            return "{$trimmed} ({$date->format('F j, Y')})";
        }

        return $trimmed !== '' ? $trimmed : $date->format('F j, Y');
    }

    private function formatSingleDate(string $dateStr): string
    {
        $date = $this->parseDate($dateStr);

        return $date ? $date->format('F j, Y') : '';
    }

    private function joinStatusAndDate(string $status, string $dateStr): string
    {
        $date = $this->parseDate($dateStr);

        return $date ? "{$status} · {$date->format('F j, Y')}" : $status;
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
