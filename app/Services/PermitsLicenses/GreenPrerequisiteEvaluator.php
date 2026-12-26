<?php

namespace App\Services\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative server-side Green Prerequisite Gate & DTI/BIR evaluator (SPEC-001 §4, SPEC-003).
 */
class GreenPrerequisiteEvaluator
{
    public const BOND_ELIGIBILITY_MESSAGE = 'A completed, valid 5-star DTI permit is required to upload a Performance Bond.';

    public const DND_FILE_RELATIONS = [
        SitePermit::TYPE_LEASE_CONTRACT => 'lease.leaseContractFile',
        SitePermit::TYPE_TAX_DECLARATION => 'lease.taxDeclarationFile',
        SitePermit::TYPE_RPT_DOCUMENT => 'lease.rptFile',
        SitePermit::TYPE_BUILDING_PERMIT => 'projectPlan.buildingPermitFile',
        SitePermit::TYPE_OCCUPANCY_PERMIT => 'projectPlan.occupancyPermitFile',
    ];

    public function evaluateDndHandoff(Site $site, CarbonImmutable $today, ?callable $fileExists = null): array
    {
        $site->loadMissing(['currentPermits', 'prerequisiteDecisions', ...array_values(self::DND_FILE_RELATIONS)]);

        return $this->evaluateLoadedDndHandoff($site, $today, $fileExists);
    }

    public function evaluateLoadedDndHandoff(Site $site, CarbonImmutable $today, ?callable $fileExists = null): array
    {
        $permits = $site->currentPermits->keyBy('permit_type');
        $decisions = $site->prerequisiteDecisions->keyBy('prerequisite_key');
        $items = [];
        foreach (SitePermit::DND_HANDOFF_TYPES as $key) {
            $items[$key] = $this->evaluateWithDndEvidence($site, $key, $decisions->get($key), $permits->get($key), $today, $fileExists);
        }

        return $items;
    }

    private function evaluateWithDndEvidence(Site $site, string $key, ?SitePrerequisiteDecision $decision, ?SitePermit $permit, CarbonImmutable $today, ?callable $fileExists = null): array
    {
        $dndFile = null;
        if ($permit === null && $site->isDndProposal() && isset(self::DND_FILE_RELATIONS[$key])) {
            $file = data_get($site, self::DND_FILE_RELATIONS[$key]);
            $isSiteEvidence = $file && (int) $file->site_id === (int) $site->id
                && str_starts_with($file->file_path, "dnd-sites/{$site->id}/");
            $isLeaseEvidence = $file && in_array($key, [SitePermit::TYPE_LEASE_CONTRACT, SitePermit::TYPE_TAX_DECLARATION, SitePermit::TYPE_RPT_DOCUMENT], true)
                && $site->lease && (int) $file->site_lease_id === (int) $site->lease->id;
            $hasFile = ($isSiteEvidence || $isLeaseEvidence)
                && filled($file->file_path)
                && ($fileExists ? $fileExists($file->file_path) : Storage::disk('local')->fileExists($file->file_path));
            if ($hasFile) {
                $dndFile = $file;
            }
        }

        return $this->evaluateGreenItem($site, $key, $decision, $permit, $today, $dndFile) + ['dnd_file' => $dndFile];
    }

    /**
     * Evaluate all 12 green prerequisites, DTI renewal requirements, and Site BIR OCN/TIN for a site.
     *
     * @return array{
     *     as_of: string,
     *     ready_for_business_permit: bool,
     *     blocking_count: int,
     *     resolved_count: int,
     *     total_count: int,
     *     blocking_reasons: array<int, array{key: string, label: string, reason: string}>,
     *     items: array<string, array<string, mixed>>,
     *     dti_renewal: array<string, mixed>,
     *     site_bir: array<string, mixed>,
     *     expiring_count: int,
     *     expired_count: int,
     *     address_pending_count: int
     * }
     */
    public function evaluate(Site $site, ?CarbonInterface $asOf = null, ?callable $fileExists = null): array
    {
        $site->loadMissing([
            'currentPermits.uploader',
            'currentPermits.addressReviewer',
            'prerequisiteDecisions.decider',
        ]);

        if ($site->isDndProposal()) {
            $site->loadMissing(array_values(self::DND_FILE_RELATIONS));
        }

        $today = ($asOf ? CarbonImmutable::instance($asOf) : CarbonImmutable::now(config('compliance.sla.timezone', 'Asia/Manila')))->startOfDay();

        return $this->evaluateLoaded($site, $today, $fileExists);
    }

    public function evaluateLoaded(Site $site, CarbonImmutable $today, ?callable $fileExists = null): array
    {
        $decisionsByKey = $site->prerequisiteDecisions->keyBy('prerequisite_key');
        $permitsByType = $site->currentPermits->keyBy('permit_type');

        $items = [];
        $blockingReasons = [];
        $resolvedCount = 0;
        $expiringCount = 0;
        $expiredCount = 0;
        $addressPendingCount = 0;

        foreach (SitePermit::GREEN_PREREQUISITE_TYPES as $key) {
            /** @var SitePrerequisiteDecision|null $decision */
            $decision = $decisionsByKey->get($key);
            /** @var SitePermit|null $permit */
            $permit = $permitsByType->get($key);

            $evaluated = $this->evaluateWithDndEvidence($site, $key, $decision, $permit, $today, $fileExists);
            $items[$key] = $evaluated;

            if ($key === SitePermit::TYPE_LEASE_CONTRACT && $site->property_tenure === Site::TENURE_OWNED) {
                continue;
            }

            if ($evaluated['passes_gate']) {
                $resolvedCount++;
            } else {
                $blockingReasons[] = [
                    'key' => $key,
                    'label' => $evaluated['label'],
                    'reason' => $evaluated['blocking_reason'],
                ];
            }

            if ($evaluated['expiring_soon']) {
                $expiringCount++;
            }
            if ($evaluated['status'] === 'expired') {
                $expiredCount++;
            }
            if ($evaluated['status'] === 'address_pending') {
                $addressPendingCount++;
            }
        }

        $dtiRenewal = $this->evaluateDtiRenewal($site, $permitsByType, $today, $decisionsByKey->get(SitePermit::TYPE_CGLI_INSURANCE));
        $siteBir = $this->evaluateSiteBir($permitsByType->get(SitePermit::TYPE_BIR_REGISTRATION_OCN));

        // Include DTI renewal sub-items (CGLI & Performance Bond) in site expiring/expired counts
        foreach (['cgli', 'performance_bond'] as $subKey) {
            if (($dtiRenewal[$subKey]['expiring_soon'] ?? false) === true) {
                $expiringCount++;
            }
            if (($dtiRenewal[$subKey]['status'] ?? null) === 'expired') {
                $expiredCount++;
            }
        }
        if ($siteBir['address_pending']) {
            $addressPendingCount++;
        }

        return [
            'as_of' => $today->toDateString(),
            'ready_for_business_permit' => $blockingReasons === [],
            'blocking_count' => count($blockingReasons),
            'resolved_count' => $resolvedCount,
            'total_count' => count(SitePermit::GREEN_PREREQUISITE_TYPES) - ($site->property_tenure === Site::TENURE_OWNED ? 1 : 0),
            'blocking_reasons' => $blockingReasons,
            'items' => $items,
            'dti_renewal' => $dtiRenewal,
            'site_bir' => $siteBir,
            'expiring_count' => $expiringCount,
            'expired_count' => $expiredCount,
            'address_pending_count' => $addressPendingCount,
        ];
    }

    /**
     * Verify whether a new or renewal Business Permit application can be started.
     *
     * @return array{allowed: bool, evaluation: array<string, mixed>, message: string}
     */
    public function evaluateForStart(Site $site, string $applicationType, ?CarbonInterface $asOf = null): array
    {
        $evaluation = $this->evaluate($site, $asOf);

        if (! $evaluation['ready_for_business_permit']) {
            $firstBlocker = $evaluation['blocking_reasons'][0]['label'] ?? 'prerequisites';

            return [
                'allowed' => false,
                'evaluation' => $evaluation,
                'message' => "Cannot start Business Permit {$applicationType}: {$evaluation['blocking_count']} green prerequisite item(s) still blocking (starting with {$firstBlocker}).",
            ];
        }

        return [
            'allowed' => true,
            'evaluation' => $evaluation,
            'message' => 'All applicable green prerequisites are complete and valid.',
        ];
    }

    /**
     * Re-evaluate live prerequisite validity before recording submission or resubmission.
     * If any item expired or became address-pending during preparation, submission is blocked
     * while the application record is retained.
     *
     * @return array{allowed: bool, evaluation: array<string, mixed>, message: string}
     */
    public function evaluateForSubmission(BusinessPermitApplication $application, ?CarbonInterface $asOf = null): array
    {
        $application->loadMissing('site');
        $evaluation = $this->evaluate($application->site, $asOf);

        if (! $evaluation['ready_for_business_permit']) {
            $expiredLabels = collect($evaluation['items'])
                ->where('status', 'expired')
                ->pluck('label')
                ->values()
                ->all();

            $message = $expiredLabels !== []
                ? 'Submission blocked while application is retained: expired prerequisite(s) must be replaced first ('.implode(', ', $expiredLabels).').'
                : "Submission blocked while application is retained: {$evaluation['blocking_count']} prerequisite item(s) require resolution.";

            return [
                'allowed' => false,
                'evaluation' => $evaluation,
                'message' => $message,
            ];
        }

        return [
            'allowed' => true,
            'evaluation' => $evaluation,
            'message' => 'All green prerequisites are valid for submission.',
        ];
    }

    /**
     * Build an immutable JSON-serializable snapshot of checklist decisions and exact file versions
     * at the moment of Business Permit submission / resubmission.
     *
     * @param  array<string, mixed>  $evaluation
     * @return array<string, mixed>
     */
    public function buildSubmissionSnapshot(Site $site, array $evaluation): array
    {
        $snapshotItems = [];

        foreach ($evaluation['items'] as $key => $item) {
            /** @var SitePermit|null $permit */
            $permit = $item['permit'];
            $dndFile = $item['dnd_file'] ?? null;
            $dndEvidence = null;
            if ($permit && $item['status'] === 'valid') {
                $checksum = Storage::disk('local')->checksum($permit->file_path, ['checksum_algo' => 'sha256']);
                if (! $checksum || ! hash_equals((string) $permit->file_sha256, $checksum)) {
                    throw ValidationException::withMessages([
                        'business_permit' => "The {$item['label']} attachment could not be verified. Upload the correct document and try again.",
                    ]);
                }
            }
            if (! $permit && $dndFile && $item['status'] === 'valid') {
                $hash = Storage::disk('local')->checksum($dndFile->file_path, ['checksum_algo' => 'sha256']);
                if (! $hash) {
                    throw ValidationException::withMessages(['business_permit' => 'The DND attachment could not be verified. Refresh the checklist before submitting.']);
                }
                $dndEvidence = $dndFile->only(['id', 'file_path', 'original_file_name', 'uploaded_by'])
                    + ['file_sha256' => $hash, 'expiry_date' => $item['dnd_expiry_date']];
            }

            $snapshotItems[$key] = [
                'label' => $item['label'],
                'source' => $item['source'],
                'applicability' => $item['applicability'],
                'is_auto_resolved' => $item['is_auto_resolved'],
                'not_applicable_reason' => $item['not_applicable_reason'],
                'status' => $item['status'],
                'dnd_file' => $dndEvidence,
                'permit' => $permit ? [
                    'id' => $permit->id,
                    'version_number' => $permit->version_number,
                    'permit_number' => $permit->permit_number,
                    'issued_date' => $permit->issued_date?->toDateString(),
                    'expiry_date' => $permit->expiry_date?->toDateString(),
                    'dti_star_rating' => $permit->dti_star_rating,
                    'pco_name' => $permit->pco_name,
                    'pco_covered_site_confirmed' => $permit->pco_covered_site_confirmed,
                    'file_path' => $permit->file_path,
                    'original_file_name' => $permit->original_file_name,
                    'file_sha256' => $permit->file_sha256,
                    'printed_address' => $permit->printed_address,
                    'address_check_status' => $permit->address_check_status,
                    'address_review_reason' => $permit->address_review_reason,
                    'address_reviewed_by' => $permit->addressReviewer?->name,
                ] : null,
            ];
        }

        return [
            'captured_at' => now(config('compliance.sla.timezone', 'Asia/Manila'))->toIso8601String(),
            'as_of' => $evaluation['as_of'],
            'site_reference' => $site->reference_code,
            'site_name' => $site->operating_name,
            'lease_reference_address' => $site->lease_reference_address,
            'facility_classification' => $site->facility_classification,
            'has_workshop' => $site->has_workshop,
            'project_type' => $site->project_type,
            'items' => $snapshotItems,
        ];
    }

    /**
     * Determine whether a prerequisite key may be marked Not Applicable on the given site.
     */
    public function canMarkNotApplicable(Site $site, string $prerequisiteKey): bool
    {
        if ($prerequisiteKey === SitePermit::TYPE_CGLI_INSURANCE) {
            return $site->requiresDtiPermit();
        }

        if (in_array($prerequisiteKey, SitePermit::ALWAYS_MANDATORY_TYPES, true)) {
            return false;
        }

        if (in_array($prerequisiteKey, SitePermit::CONSTRUCTION_BASELINE_TYPES, true)) {
            return $site->allowsConstructionPermitWaiver();
        }

        if ($prerequisiteKey === SitePermit::TYPE_BUILDING_INSPECTION && $site->isGroundUpConstruction()) {
            return false; // Auto-resolved N/A
        }

        if ($prerequisiteKey === SitePermit::TYPE_DTI_PERMIT && ! $site->requiresDtiPermit()) {
            return false; // Auto-resolved N/A
        }

        return in_array($prerequisiteKey, SitePermit::GREEN_PREREQUISITE_TYPES, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluateGreenItem(
        Site $site,
        string $key,
        ?SitePrerequisiteDecision $decision,
        ?SitePermit $permit,
        CarbonImmutable $today,
        ?SiteFile $dndFile
    ): array {
        $label = SitePermit::TYPES[$key] ?? $key;
        $isDndSource = in_array($key, SitePermit::DND_HANDOFF_TYPES, true);
        $source = $isDndSource ? 'DND / Baseline' : 'Permits & Licenses';
        $requiresAddressCheck = in_array($key, SitePermit::ADDRESS_CHECKED_TYPES, true);
        $reminderMonths = $key === SitePermit::TYPE_PCO_DENR_ACCREDITATION ? 6 : 2;

        // 1. Auto-resolved N/A rules
        if ($key === SitePermit::TYPE_LEASE_CONTRACT && $site->property_tenure === Site::TENURE_OWNED) {
            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'is_auto_resolved' => true, 'can_decide' => false, 'can_mark_na' => false,
                'not_applicable_reason' => 'The dealer owns the property.', 'status' => 'not_applicable',
                'passes_gate' => true, 'blocking_reason' => '', 'permit' => $permit, 'decision' => $decision,
                'requires_address_check' => false, 'expiring_soon' => false, 'reminder_months' => $reminderMonths,
            ]);
        }
        if ($key === SitePermit::TYPE_BUILDING_INSPECTION && $site->isGroundUpConstruction()) {
            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'is_auto_resolved' => true,
                'can_decide' => false,
                'can_mark_na' => false,
                'not_applicable_reason' => 'Automatically Not Applicable for ground-up construction (SPEC-001 §4).',
                'status' => 'not_applicable',
                'passes_gate' => true,
                'blocking_reason' => '',
                'permit' => $permit,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => false,
                'reminder_months' => $reminderMonths,
            ]);
        }

        if ($key === SitePermit::TYPE_DTI_PERMIT && ! $site->requiresDtiPermit()) {
            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'is_auto_resolved' => true,
                'can_decide' => false,
                'can_mark_na' => false,
                'not_applicable_reason' => 'Automatically Not Applicable — facility is neither 3S nor equipped with a workshop.',
                'status' => 'not_applicable',
                'passes_gate' => true,
                'blocking_reason' => '',
                'permit' => $permit,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => false,
                'reminder_months' => $reminderMonths,
            ]);
        }

        // 2. Items are required by default. Only waivable items can use a recorded exception.
        $canMarkNa = $this->canMarkNotApplicable($site, $key);
        if ($canMarkNa && $decision?->applicability === SitePrerequisiteDecision::NOT_APPLICABLE) {
            $naReason = $decision?->not_applicable_reason;
            $hasReason = filled($naReason);

            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'is_auto_resolved' => false,
                'can_decide' => true,
                'can_mark_na' => $canMarkNa,
                'not_applicable_reason' => $naReason,
                'status' => $hasReason ? 'not_applicable' : 'undecided',
                'passes_gate' => $hasReason,
                'blocking_reason' => $hasReason ? '' : 'Not Applicable decision requires a recorded reason.',
                'permit' => $permit,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => false,
                'reminder_months' => $reminderMonths,
            ]);
        }

        // 3. Evaluate required documents for validity, covered-site confirmation, and address verification.
        if ($permit === null) {
            $expiry = $dndFile && $key === SitePermit::TYPE_LEASE_CONTRACT ? $site->lease->applicableEndDate()?->toDateString() : null;
            $expired = $expiry !== null && $expiry < $today->toDateString();
            $status = $dndFile ? ($expired ? 'expired' : 'valid') : 'missing';

            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::APPLICABLE,
                'is_auto_resolved' => false,
                'can_decide' => $canMarkNa,
                'can_mark_na' => $canMarkNa,
                'not_applicable_reason' => null,
                'status' => $status,
                'passes_gate' => $status === 'valid',
                'blocking_reason' => match ($status) {
                    'missing' => 'Required document has not been uploaded yet.',
                    'expired' => "Lease expired on {$expiry}. Update the lease evidence in Dealer Development.",
                    default => '',
                },
                'dnd_expiry_date' => $expiry,
                'permit' => null,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => $expiry !== null && ! $expired && $expiry <= $today->addMonthsNoOverflow($reminderMonths)->toDateString(),
                'reminder_months' => $reminderMonths,
            ]);
        }

        if (! PermitComplianceStorage::hasFile($permit->file_path)) {
            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::APPLICABLE,
                'is_auto_resolved' => false,
                'can_decide' => $canMarkNa,
                'can_mark_na' => $canMarkNa,
                'not_applicable_reason' => null,
                'status' => 'missing',
                'passes_gate' => false,
                'blocking_reason' => 'The saved attachment is unavailable. Upload the document again.',
                'permit' => $permit,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => false,
                'reminder_months' => $reminderMonths,
            ]);
        }

        if ($permit->isExpired($today)) {
            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::APPLICABLE,
                'is_auto_resolved' => false,
                'can_decide' => $canMarkNa,
                'can_mark_na' => $canMarkNa,
                'not_applicable_reason' => null,
                'status' => 'expired',
                'passes_gate' => false,
                'blocking_reason' => 'Expired on '.$permit->expiry_date->format('F j, Y').'. Upload a renewed document.',
                'permit' => $permit,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => false,
                'reminder_months' => $reminderMonths,
            ]);
        }

        if ($requiresAddressCheck && ! $permit->isAddressCleared()) {
            return $this->makeItemResult($key, $label, $source, [
                'applicability' => SitePrerequisiteDecision::APPLICABLE,
                'is_auto_resolved' => false,
                'can_decide' => $canMarkNa,
                'can_mark_na' => $canMarkNa,
                'not_applicable_reason' => null,
                'status' => 'address_pending',
                'passes_gate' => false,
                'blocking_reason' => 'Material address discrepancy is pending review (confirm same site with reason or upload corrected permit).',
                'permit' => $permit,
                'decision' => $decision,
                'requires_address_check' => $requiresAddressCheck,
                'expiring_soon' => $permit->isExpiringWithinMonths($reminderMonths, $today),
                'reminder_months' => $reminderMonths,
            ]);
        }

        $expiringSoon = $permit->expiry_date !== null && $permit->isExpiringWithinMonths($reminderMonths, $today);

        return $this->makeItemResult($key, $label, $source, [
            'applicability' => SitePrerequisiteDecision::APPLICABLE,
            'is_auto_resolved' => false,
            'can_decide' => $canMarkNa,
            'can_mark_na' => $canMarkNa,
            'not_applicable_reason' => null,
            'status' => 'valid',
            'passes_gate' => true,
            'blocking_reason' => '',
            'permit' => $permit,
            'decision' => $decision,
            'requires_address_check' => $requiresAddressCheck,
            'expiring_soon' => $expiringSoon,
            'reminder_months' => $reminderMonths,
        ]);
    }

    /**
     * @param  Collection<string, SitePermit>  $permitsByType
     * @return array<string, mixed>
     */
    private function evaluateDtiRenewal(
        Site $site, Collection $permitsByType, CarbonImmutable $today, ?SitePrerequisiteDecision $cgliDecision
    ): array {
        $required = $site->requiresDtiPermit();
        /** @var SitePermit|null $dti */
        $dti = $permitsByType->get(SitePermit::TYPE_DTI_PERMIT);
        /** @var SitePermit|null $cgli */
        $cgli = $permitsByType->get(SitePermit::TYPE_CGLI_INSURANCE);
        /** @var SitePermit|null $bond */
        $bond = $permitsByType->get(SitePermit::TYPE_PERFORMANCE_BOND);

        $ratingNeeded = $required && ($dti === null || $dti->dti_star_rating === null);
        $bondLocked = $required && ($ratingNeeded || ! $dti->expiry_date || $dti->isExpired($today) || ! $dti->isAddressCleared());
        $bondRequired = $required && ! $bondLocked && $dti->dti_star_rating === 5;
        $cgliOptional = $required
            && $cgliDecision?->applicability === SitePrerequisiteDecision::NOT_APPLICABLE
            && filled($cgliDecision->not_applicable_reason);

        return [
            'required' => $required,
            'reason' => $required
                ? ($site->facility_classification === '3S' ? 'Applies to 3S dealership facility.' : 'Applies because this site has a workshop.')
                : 'Not applicable — site is neither 3S nor equipped with a workshop.',
            'dti_permit' => $dti,
            'star_rating' => $dti?->dti_star_rating,
            'rating_needed' => $ratingNeeded,
            'cgli' => [
                'required' => $required,
                'permit' => $cgli,
                'optional' => $cgliOptional,
                'status' => $this->simpleExpiryStatus($required && ! $cgliOptional, $cgli, $today),
                'expiring_soon' => ! $cgliOptional && $cgli !== null && $cgli->isExpiringWithinMonths(2, $today),
            ],
            'performance_bond' => [
                'required' => $bondRequired,
                'rating_needed' => $ratingNeeded,
                'permit' => $bond,
                'status' => $bondLocked
                    ? 'locked'
                    : $this->simpleExpiryStatus($bondRequired, $bond, $today),
                'expiring_soon' => $bondRequired && $bond !== null && $bond->isExpiringWithinMonths(2, $today),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluateSiteBir(?SitePermit $birPermit): array
    {
        $addressPending = $birPermit !== null && ! $birPermit->isAddressCleared();

        return [
            'permit' => $birPermit,
            'status' => match (true) {
                $birPermit === null => 'missing',
                blank($birPermit->bir_ocn) || blank($birPermit->bir_tin) => 'incomplete',
                $addressPending => 'address_pending',
                default => 'recorded',
            },
            'address_pending' => $addressPending,
        ];
    }

    private function simpleExpiryStatus(bool $required, ?SitePermit $permit, CarbonImmutable $today): string
    {
        if (! $required) {
            return 'not_applicable';
        }
        if ($permit === null) {
            return 'missing';
        }
        if ($permit->isExpired($today)) {
            return 'expired';
        }

        return 'valid';
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function makeItemResult(string $key, string $label, string $source, array $attributes): array
    {
        return array_merge([
            'key' => $key,
            'label' => $label,
            'source' => $source,
        ], $attributes);
    }
}
