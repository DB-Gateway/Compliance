<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SitePermit extends Model
{
    use HasFactory;

    // 5 DND / Baseline green prerequisites (Sheet1 rows 20–22, 40, 50)
    public const TYPE_LEASE_CONTRACT = 'lease_contract';

    public const TYPE_TAX_DECLARATION = 'tax_declaration';

    public const TYPE_RPT_DOCUMENT = 'rpt_document';

    public const TYPE_BUILDING_PERMIT = 'building_permit';

    public const TYPE_OCCUPANCY_PERMIT = 'occupancy_permit';

    // 7 Permits & Licenses green prerequisites (Sheet1 rows 59–77)
    public const TYPE_BFP_FSIC = 'bfp_fsic';

    public const TYPE_SANITARY_PERMIT = 'sanitary_permit';

    public const TYPE_BUILDING_INSPECTION = 'building_inspection_certificate';

    public const TYPE_DTI_PERMIT = 'dti_permit';

    public const TYPE_DEALER_DENR = 'dealer_denr_certificate';

    public const TYPE_PCO_DENR_ACCREDITATION = 'pco_denr_accreditation';

    public const TYPE_DEALER_HWGR = 'dealer_hwgr_certificate';

    // DTI renewal sub-requirements (outside green Business Permit gate)
    public const TYPE_CGLI_INSURANCE = 'cgli_insurance';

    public const TYPE_PERFORMANCE_BOND = 'performance_bond';

    // Separate site-level non-gate BIR record
    public const TYPE_BIR_REGISTRATION_OCN = 'bir_registration_ocn';

    public const DND_HANDOFF_TYPES = [
        self::TYPE_LEASE_CONTRACT,
        self::TYPE_TAX_DECLARATION,
        self::TYPE_RPT_DOCUMENT,
        self::TYPE_BUILDING_PERMIT,
        self::TYPE_OCCUPANCY_PERMIT,
    ];

    public const GREEN_PREREQUISITE_TYPES = [
        self::TYPE_LEASE_CONTRACT,
        self::TYPE_TAX_DECLARATION,
        self::TYPE_RPT_DOCUMENT,
        self::TYPE_BUILDING_PERMIT,
        self::TYPE_OCCUPANCY_PERMIT,
        self::TYPE_BFP_FSIC,
        self::TYPE_SANITARY_PERMIT,
        self::TYPE_BUILDING_INSPECTION,
        self::TYPE_DTI_PERMIT,
        self::TYPE_DEALER_DENR,
        self::TYPE_PCO_DENR_ACCREDITATION,
        self::TYPE_DEALER_HWGR,
    ];

    public const ALWAYS_MANDATORY_TYPES = [
        self::TYPE_LEASE_CONTRACT,
        self::TYPE_TAX_DECLARATION,
        self::TYPE_RPT_DOCUMENT,
        self::TYPE_BFP_FSIC,
    ];

    public const CONSTRUCTION_BASELINE_TYPES = [
        self::TYPE_BUILDING_PERMIT,
        self::TYPE_OCCUPANCY_PERMIT,
    ];

    public const DTI_RENEWAL_TYPES = [
        self::TYPE_CGLI_INSURANCE,
        self::TYPE_PERFORMANCE_BOND,
    ];

    /**
     * Site-location permits subject to lease-reference address comparison (SPEC-003).
     * Excludes CGLI insurance, Performance Bond, and DND baseline lease/property/construction items.
     */
    public const ADDRESS_CHECKED_TYPES = [
        self::TYPE_BFP_FSIC,
        self::TYPE_SANITARY_PERMIT,
        self::TYPE_BUILDING_INSPECTION,
        self::TYPE_DTI_PERMIT,
        self::TYPE_DEALER_DENR,
        self::TYPE_PCO_DENR_ACCREDITATION,
        self::TYPE_DEALER_HWGR,
        self::TYPE_BIR_REGISTRATION_OCN,
    ];

    public const EXPIRING_TYPES_REQUIRING_DATE = [
        self::TYPE_BFP_FSIC,
        self::TYPE_SANITARY_PERMIT,
        self::TYPE_DTI_PERMIT,
        self::TYPE_CGLI_INSURANCE,
        self::TYPE_PERFORMANCE_BOND,
        self::TYPE_PCO_DENR_ACCREDITATION,
    ];

    public const TYPES = [
        self::TYPE_LEASE_CONTRACT => 'Lease Contract',
        self::TYPE_TAX_DECLARATION => 'Tax Declaration',
        self::TYPE_RPT_DOCUMENT => 'Real Property Tax (RPT) Document',
        self::TYPE_BUILDING_PERMIT => 'Building Permit',
        self::TYPE_OCCUPANCY_PERMIT => 'Occupancy Permit',
        self::TYPE_BFP_FSIC => 'BFP Fire Safety Inspection Certificate (FSIC)',
        self::TYPE_SANITARY_PERMIT => 'Sanitary Permit',
        self::TYPE_BUILDING_INSPECTION => 'Building Inspection Certificate',
        self::TYPE_DTI_PERMIT => 'DTI Permit',
        self::TYPE_DEALER_DENR => 'Dealer DENR Certificate',
        self::TYPE_PCO_DENR_ACCREDITATION => 'PCO DENR Certificate of Accreditation',
        self::TYPE_DEALER_HWGR => 'Dealer HWGR Certificate',
        self::TYPE_CGLI_INSURANCE => 'CGLI Insurance Policy',
        self::TYPE_PERFORMANCE_BOND => 'DTI 5-Star Performance Bond',
        self::TYPE_BIR_REGISTRATION_OCN => 'Site BIR Registration (OCN & TIN)',
    ];

    public const ADDRESS_NOT_APPLICABLE = 'not_applicable';

    public const ADDRESS_MATCHED = 'matched';

    public const ADDRESS_SPACING_NOTICE = 'spacing_notice';

    public const ADDRESS_POSTAL_CODE_WARNING = 'postal_code_warning';

    public const ADDRESS_MATERIAL_MISMATCH = 'material_mismatch';

    public const ADDRESS_CONFIRMED_SAME_SITE = 'confirmed_same_site';

    protected $fillable = [
        'site_id',
        'permit_type',
        'version_number',
        'is_current',
        'superseded_by_id',
        'permit_number',
        'issued_date',
        'expiry_date',
        'dti_star_rating',
        'pco_name',
        'pco_covered_site_confirmed',
        'bir_ocn',
        'bir_tin',
        'file_path',
        'original_file_name',
        'mime_type',
        'file_size',
        'file_sha256',
        'printed_address',
        'compared_reference_address',
        'address_check_status',
        'address_check_message',
        'address_reviewed_by',
        'address_reviewed_at',
        'address_review_reason',
        'notes',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_current' => 'boolean',
            'issued_date' => 'date',
            'expiry_date' => 'date',
            'dti_star_rating' => 'integer',
            'pco_covered_site_confirmed' => 'boolean',
            'file_size' => 'integer',
            'address_reviewed_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function addressReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'address_reviewed_by');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->permit_type] ?? $this->permit_type;
    }

    public function requiresAddressCheck(): bool
    {
        return in_array($this->permit_type, self::ADDRESS_CHECKED_TYPES, true);
    }

    public function isAddressCleared(): bool
    {
        if (! $this->requiresAddressCheck() || ($this->address_check_status === self::ADDRESS_NOT_APPLICABLE && blank($this->printed_address))) {
            return true;
        }

        return in_array($this->address_check_status, [
            self::ADDRESS_MATCHED,
            self::ADDRESS_SPACING_NOTICE,
            self::ADDRESS_POSTAL_CODE_WARNING,
            self::ADDRESS_CONFIRMED_SAME_SITE,
        ], true);
    }

    public function isExpired(?CarbonInterface $asOf = null): bool
    {
        if ($this->expiry_date === null) {
            return false;
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $today = $asOf ? CarbonImmutable::instance($asOf)->timezone($timezone) : CarbonImmutable::now($timezone);

        return $this->expiry_date->toDateString() < $today->toDateString();
    }

    public function isExpiringWithinMonths(int $months, ?CarbonInterface $asOf = null): bool
    {
        if ($this->expiry_date === null) {
            return false;
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $today = $asOf ? CarbonImmutable::instance($asOf)->timezone($timezone) : CarbonImmutable::now($timezone);
        $threshold = $today->addMonthsNoOverflow($months);

        $expiry = $this->expiry_date->toDateString();

        return $expiry >= $today->toDateString() && $expiry <= $threshold->toDateString();
    }
}
