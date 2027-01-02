<?php

namespace App\Models;

use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use App\Services\PermitsLicenses\PermitReferenceSequence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class Site extends Model
{
    use HasFactory;

    public const DEALER_STATUS_ACTIVE = 'active';

    public const DEALER_STATUS_CLOSED = 'closed';

    public const ORIGIN_DND_PROPOSAL = 'dnd_proposal';

    public const ORIGIN_EXISTING_OPERATING = 'existing_operating_site';

    public const ORIGINS = [
        self::ORIGIN_DND_PROPOSAL => 'DND Proposal Site',
        self::ORIGIN_EXISTING_OPERATING => 'Existing Operating Site',
    ];

    public const TENURE_LEASED = 'leased';
    public const TENURE_OWNED = 'owned';

    public const FACILITY_TYPE_MAIN = 'main';

    public const FACILITY_TYPE_SATELLITE = 'satellite';

    public const FACILITY_TYPE_STOCKYARD = 'stockyard';

    public const FACILITY_TYPES = [
        self::FACILITY_TYPE_MAIN => 'Main Facility',
        self::FACILITY_TYPE_SATELLITE => 'Satellite',
        self::FACILITY_TYPE_STOCKYARD => 'Stock Yard',
    ];

    public const PROJECT_GROUND_UP = 'ground_up';

    public const PROJECT_RENOVATION = 'renovation';

    public const PROJECT_TYPES = [
        self::PROJECT_GROUND_UP => 'Ground-Up Construction',
        self::PROJECT_RENOVATION => 'Renovation',
    ];

    public const CLASSIFICATIONS = [
        '3S' => '3S (Sales, Service, Spare Parts)',
        '2S' => '2S (Service & Spare Parts)',
        '1S' => '1S (Sales Showroom Only)',
        'Mall Inline' => 'Mall Inline',
        'Car Display only' => 'Car Display Only',
        'Service only' => 'Service Only',
        'Stock Yard' => 'Stock Yard',
    ];

    public const LEGACY_4S_CLASSIFICATION_LABEL = '4S (Sales, Service, Spare Parts, Body & Paint)';

    public const REGIONS = [
        'NCR District 1' => 'NCR District 1',
        'NCR District 2' => 'NCR District 2',
        'NCR District 3' => 'NCR District 3',
        'NCR District 4' => 'NCR District 4',
        'North Luzon' => 'North Luzon',
        'South Luzon' => 'South Luzon',
        'Visayas' => 'Visayas',
        'North Mindanao' => 'North Mindanao',
        'South Mindanao' => 'South Mindanao',
    ];

    protected $fillable = [
        'current_lease_id',
        'reference_code',
        'company_id',
        'area_id',
        'branch_id',
        'parent_site_id',
        'operating_name',
        'origin_type',
        'property_tenure',
        'facility_type',
        'facility_classification',
        'facility_hub',
        'has_workshop',
        'project_type',
        'lease_reference_address',
        'city',
        'region',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'has_workshop' => 'boolean',
            'paused_permit_requests' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('renewal_samples', function (Builder $query) {
            // Historical renewal demos have known site identities and specimen PDFs.
            // Retain sites that DND adopted or that have since received real evidence.
            $hash = CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256;
            $query->whereNot(function (Builder $sample) use ($hash) {
                $sample->where('origin_type', self::ORIGIN_EXISTING_OPERATING)
                    ->where(fn ($sites) => $sites
                        ->where(['reference_code' => 'DEALER-2026-001', 'operating_name' => 'Gateway Fairview Motors (Quezon City)'])
                        ->orWhere(fn ($cebu) => $cebu->where('reference_code', 'DEALER-2026-002')->where('operating_name', 'Gateway Cebu North')))
                    ->whereDoesntHave('dealerApplication')
                    ->whereHas('permits', fn ($permit) => $permit->where('file_sha256', $hash))
                    ->whereDoesntHave('permits', fn ($permit) => $permit
                        ->whereNull('file_sha256')->orWhere('file_sha256', '!=', $hash)->orWhere('version_number', '>', 1))
                    ->whereDoesntHave('businessPermitApplications', fn ($app) => $app
                        ->where('application_reference', '!=', 'BP-2025-04821')
                        ->orWhereNull('permit_file_sha256')->orWhere('permit_file_sha256', '!=', $hash)
                        ->orWhereNotNull('receipt_file_path')->orWhereNotNull('ctc_file_path')->orHas('submissions'));
            });
        });

        static::saved(function (Site $site): void {
            if ($site->wasRecentlyCreated || $site->wasChanged('city')) {
                LocationPreset::clearDirectoryCache();
            }
        });
        static::deleted(function (Site $site): void {
            if (filled($site->city)) {
                LocationPreset::clearDirectoryCache();
            }
        });
    }

    public static function nextReferenceCode(): string
    {
        $year = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;
        return PermitReferenceSequence::reserve("DEALER-{$year}-", 3, static::withoutGlobalScope('renewal_samples')->toBase(), 'reference_code');
    }

    public function isDealerActive(): bool
    {
        return $this->dealer_operational_status === self::DEALER_STATUS_ACTIVE;
    }

    public function isDealerClosed(): bool
    {
        return $this->dealer_operational_status === self::DEALER_STATUS_CLOSED;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function corporateDocuments(): HasMany
    {
        return $this->hasMany(CorporateDocument::class);
    }

    public function currentCorporateDocuments(): HasMany
    {
        return $this->hasMany(CorporateDocument::class)->where('is_current', true);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function parentSite(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_site_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function prerequisiteDecisions(): HasMany
    {
        return $this->hasMany(SitePrerequisiteDecision::class);
    }

    public function permits(): HasMany
    {
        return $this->hasMany(SitePermit::class)->orderByDesc('version_number');
    }

    public function currentPermits(): HasMany
    {
        return $this->hasMany(SitePermit::class)->where('is_current', true);
    }

    public function businessPermitApplications(): HasMany
    {
        return $this->hasMany(BusinessPermitApplication::class)->orderByDesc('permit_year')->orderByDesc('id');
    }

    public function dealerApplication(): HasOne
    {
        return $this->hasOne(DealerApplication::class);
    }

    /** @var array<int, bool> */
    private static array $currentLeaseColumnCache = [];

    /** @var array<int, bool> */
    private static array $leaseFilesColumnCache = [];

    public static function hasCurrentLeaseColumn(): bool
    {
        $containerId = spl_object_id(app());

        return self::$currentLeaseColumnCache[$containerId] ??= Schema::hasColumn((new self)->getTable(), 'current_lease_id');
    }

    public static function hasLeaseFilesColumn(): bool
    {
        $containerId = spl_object_id(app());

        return self::$leaseFilesColumnCache[$containerId] ??= Schema::hasColumn('site_files', 'site_lease_id');
    }

    public function lease(): BelongsTo|HasOne
    {
        return self::hasCurrentLeaseColumn()
            ? $this->belongsTo(SiteLease::class, 'current_lease_id')
            : $this->hasOne(SiteLease::class);
    }

    public function projectPlan(): HasOne
    {
        return $this->hasOne(SiteProjectPlan::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(SiteFile::class)->orderByDesc('id');
    }

    public function evidenceFiles(?bool $hasLeaseFiles = null): Collection
    {
        $files = $this->files;
        if ($hasLeaseFiles ?? self::hasLeaseFilesColumn()) {
            $files = $files->merge($this->lease?->files ?? collect());
        }

        return $files->keyBy('id')->values();
    }

    public function isGroundUpConstruction(): bool
    {
        return $this->project_type === self::PROJECT_GROUND_UP;
    }

    public function isExistingOperatingSite(): bool
    {
        return $this->origin_type === self::ORIGIN_EXISTING_OPERATING;
    }

    public function scopeAvailableToPermits(Builder $query): Builder
    {
        return $query->where(fn (Builder $sites) => $sites
            ->where('origin_type', '!=', self::ORIGIN_DND_PROPOSAL)
            ->orWhereDoesntHave('dealerApplication')
            ->orWhereHas('dealerApplication', fn (Builder $application) => $application
                ->where('noa_status', 'signed_and_notarized')
                ->whereHas('noaFile', fn (Builder $file) => $file
                    ->whereColumn('site_files.site_id', 'dealer_applications.site_id')
                    ->where('file_path', '!=', ''))));
    }

    public function isAvailableToPermits(?callable $fileExists = null): bool
    {
        return ! $this->isDndProposal()
            || ! $this->dealerApplication
            || $this->dealerApplication->hasConfirmedNoticeOfAward($fileExists);
    }

    public function isDndProposal(): bool
    {
        return $this->origin_type === self::ORIGIN_DND_PROPOSAL;
    }

    public function requiresDtiPermit(): bool
    {
        return $this->facility_classification === '3S' || $this->has_workshop;
    }

    public function allowsConstructionPermitWaiver(): bool
    {
        return $this->isExistingOperatingSite() || $this->project_type === self::PROJECT_RENOVATION;
    }

    public function canUserManageBaselineDocs(User $user): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        return $user->isPermitsLicenses() && $this->isExistingOperatingSite();
    }

    public function currentPermit(string $permitType): ?SitePermit
    {
        if ($this->relationLoaded('currentPermits')) {
            return $this->currentPermits->firstWhere('permit_type', $permitType);
        }

        return $this->currentPermits()->where('permit_type', $permitType)->first();
    }

    public function expiringPermits(CarbonInterface $today): Collection
    {
        $due = $this->currentPermits->toBase()->filter(function (SitePermit $permit) use ($today): bool {
            $months = $permit->permit_type === SitePermit::TYPE_PCO_DENR_ACCREDITATION ? 6 : 2;

            return $permit->isExpired($today) || $permit->isExpiringWithinMonths($months, $today);
        });
        $businessPermit = $this->latestIssuedBusinessPermit();
        if ($businessPermit && ($businessPermit->isExpired($today) || $businessPermit->isExpiringWithinMonths(2, $today))) {
            $due->push($businessPermit);
        }

        return $due;
    }

    public function currentBusinessPermitPackage(): ?BusinessPermitApplication
    {
        $applications = $this->businessPermitApplications;
        return $applications->first(fn ($application) => ! $application->isIssued()) ?? $applications->first();
    }

    public function latestIssuedBusinessPermit(): ?BusinessPermitApplication
    {
        if ($this->relationLoaded('businessPermitApplications')) {
            return $this->businessPermitApplications
                ->firstWhere('status', BusinessPermitApplication::STATUS_ISSUED);
        }

        return $this->businessPermitApplications()
            ->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->first();
    }
}
