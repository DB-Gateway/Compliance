<?php

namespace App\Models;

use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitReferenceSequence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessPermitApplication extends Model
{
    use HasFactory;

    public const TYPE_NEW = 'new';

    public const TYPE_RENEWAL = 'renewal';

    public const TYPES = [
        self::TYPE_NEW => 'New Application',
        self::TYPE_RENEWAL => 'Renewal',
    ];

    public const STATUS_PREPARING = 'preparing';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_LGU_CORRECTION = 'lgu_correction_required';

    public const STATUS_ISSUED = 'issued';

    public const STATUSES = [
        self::STATUS_PREPARING => 'Preparing',
        self::STATUS_SUBMITTED => 'Submitted to LGU',
        self::STATUS_LGU_CORRECTION => 'LGU Correction Required',
        self::STATUS_ISSUED => 'Issued',
    ];

    public const CTC_PENDING = 'pending';

    public const CTC_OBTAINED = 'obtained';

    protected $fillable = [
        'site_id',
        'application_reference',
        'application_type',
        'permit_year',
        'status',
        'started_by',
        'started_at',
        'issued_permit_number',
        'issued_date',
        'printed_expiry_date',
        'confirmed_expiry_date',
        'expiry_override_confirmed',
        'permit_file_path',
        'permit_original_file_name',
        'permit_file_sha256',
        'printed_address',
        'compared_reference_address',
        'address_check_status',
        'address_check_message',
        'address_reviewed_by',
        'address_reviewed_at',
        'address_review_reason',
        'issued_by',
        'issued_recorded_at',
        'receipt_number',
        'receipt_file_path',
        'receipt_original_file_name',
        'receipt_recorded_at',
        'ctc_status',
        'ctc_file_path',
        'ctc_original_file_name',
        'ctc_recorded_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'permit_year' => 'integer',
            'started_at' => 'datetime',
            'issued_date' => 'date',
            'printed_expiry_date' => 'date',
            'confirmed_expiry_date' => 'date',
            'expiry_override_confirmed' => 'boolean',
            'address_reviewed_at' => 'datetime',
            'issued_recorded_at' => 'datetime',
            'receipt_recorded_at' => 'datetime',
            'ctc_recorded_at' => 'datetime',
        ];
    }

    public static function nextReference(int $permitYear): string
    {
        return PermitReferenceSequence::reserve("BP-{$permitYear}-", 4, static::query()->toBase(), 'application_reference');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function addressReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'address_reviewed_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(BusinessPermitSubmission::class)->orderByDesc('submission_number');
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
    }

    public function isExpired(?CarbonInterface $asOf = null): bool
    {
        if (! $this->isIssued() || $this->confirmed_expiry_date === null) {
            return false;
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $today = $asOf ? CarbonImmutable::instance($asOf)->timezone($timezone) : CarbonImmutable::now($timezone);

        return $this->confirmed_expiry_date->toDateString() < $today->toDateString();
    }

    public function isExpiringWithinMonths(int $months, ?CarbonInterface $asOf = null): bool
    {
        if (! $this->isIssued() || $this->confirmed_expiry_date === null) {
            return false;
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $today = $asOf ? CarbonImmutable::instance($asOf)->timezone($timezone) : CarbonImmutable::now($timezone);
        $threshold = $today->addMonthsNoOverflow($months);

        $expiry = $this->confirmed_expiry_date->toDateString();

        return $expiry >= $today->toDateString() && $expiry <= $threshold->toDateString();
    }

    public function isAddressCleared(): bool
    {
        return in_array($this->address_check_status, [
            SitePermit::ADDRESS_NOT_APPLICABLE,
            SitePermit::ADDRESS_MATCHED,
            SitePermit::ADDRESS_SPACING_NOTICE,
            SitePermit::ADDRESS_POSTAL_CODE_WARNING,
            SitePermit::ADDRESS_CONFIRMED_SAME_SITE,
        ], true);
    }

    public function hasReceipt(): bool
    {
        return filled($this->receipt_number) && filled($this->receipt_file_path);
    }

    public function hasCtc(): bool
    {
        return $this->ctc_status === self::CTC_OBTAINED && filled($this->ctc_file_path);
    }

    public function hasValidIssuedPermit(?CarbonInterface $asOf = null): bool
    {
        return $this->isIssued()
            && $this->confirmed_expiry_date !== null
            && ! $this->isExpired($asOf)
            && $this->isAddressCleared()
            && PermitComplianceStorage::hasFile($this->permit_file_path);
    }

    /**
     * Downstream handoff contract for Sales Support / LTO checklist (SPEC-001 §5):
     * Complete only when the permit is issued, valid (unexpired), has its official receipt, and has its CTC on file.
     */
    public function isLtoBusinessPermitReady(?CarbonInterface $asOf = null): bool
    {
        return $this->hasValidIssuedPermit($asOf)
            && $this->hasReceipt()
            && $this->hasCtc()
            && PermitComplianceStorage::hasFile($this->receipt_file_path)
            && PermitComplianceStorage::hasFile($this->ctc_file_path);
    }
}
