<?php

namespace App\Models;

use App\Services\PermitsLicenses\PermitReferenceSequence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Site extends Model
{
    use HasFactory;

    public const ORIGIN_DND_PROPOSAL = 'dnd_proposal';

    public const ORIGIN_EXISTING_OPERATING = 'existing_operating_site';

    public const ORIGINS = [
        self::ORIGIN_DND_PROPOSAL => 'DND Proposal Site',
        self::ORIGIN_EXISTING_OPERATING => 'Existing Operating Site',
    ];

    public const TENURE_LEASED = 'leased';

    public const FACILITY_TYPE_MAIN = 'main';

    public const FACILITY_TYPE_SATELLITE = 'satellite';

    public const FACILITY_TYPES = [
        self::FACILITY_TYPE_MAIN => 'Main Facility',
        self::FACILITY_TYPE_SATELLITE => 'Satellite',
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
        ];
    }

    public static function nextReferenceCode(): string
    {
        $year = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;
        return PermitReferenceSequence::reserve("SITE-{$year}-", 3, static::query()->toBase(), 'reference_code');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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

    public function lease(): HasOne
    {
        return $this->hasOne(SiteLease::class);
    }

    public function projectPlan(): HasOne
    {
        return $this->hasOne(SiteProjectPlan::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(SiteFile::class)->orderByDesc('id');
    }

    public function isGroundUpConstruction(): bool
    {
        return $this->project_type === self::PROJECT_GROUND_UP;
    }

    public function isExistingOperatingSite(): bool
    {
        return $this->origin_type === self::ORIGIN_EXISTING_OPERATING;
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
