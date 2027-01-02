<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class SiteLease extends Model
{
    use HasFactory;

    public const NOTICE_MONTHS = 6;

    public const APPLICABLE_END_SQL = '(CASE WHEN pretermination_date > start_date AND pretermination_date <= end_date THEN pretermination_date ELSE end_date END)';

    public function hasPretermination(): bool
    {
        return $this->pretermination_date && $this->start_date && $this->end_date
            && $this->pretermination_date->gt($this->start_date) && $this->pretermination_date->lte($this->end_date);
    }

    public function applicableEndDate(): ?CarbonImmutable
    {
        return ($this->hasPretermination() ? $this->pretermination_date : $this->end_date)?->toImmutable();
    }

    public static function noticeCutoff(CarbonImmutable $today): CarbonImmutable
    {
        // An August 31 expiry has a February 28/29 reminder.
        $cutoff = $today->addMonthsNoOverflow(self::NOTICE_MONTHS);

        return $today->isLastOfMonth() ? $cutoff->endOfMonth() : $cutoff;
    }

    protected static function booted(): void
    {
        static::created(function (SiteLease $lease): void {
            if ($lease->site_id && Schema::hasColumn('sites', 'current_lease_id')) {
                Site::whereKey($lease->site_id)->whereNull('current_lease_id')
                    ->update(['current_lease_id' => $lease->id]);
            }
        });
        static::saved(function (SiteLease $lease): void {
            if ($lease->wasRecentlyCreated || $lease->wasChanged('city')) {
                LocationPreset::clearDirectoryCache();
            }
        });
        static::deleted(function (SiteLease $lease): void {
            if (filled($lease->city)) {
                LocationPreset::clearDirectoryCache();
            }
        });
    }

    public const TERM_FIELDS = [
        'lease_contract_file_id', 'start_date', 'end_date', 'monthly_rent', 'annual_escalation', 'escalation_start_date', 'pretermination_date',
    ];

    protected $fillable = [
        'site_id',
        'lease_contract_file_id',
        'tax_declaration_file_id',
        'rpt_file_id',
        'site_plan_file_id',
        'pretermination_file_id',
        'site_address',
        'lot_area',
        'city',
        'region',
        'start_date',
        'end_date',
        'monthly_rent',
        'annual_escalation',
        'escalation_start_date',
        'pretermination_date',
        'renewal_intent',
        'renewal_duration_months',
        'renewal_end_date',
        'renewal_draft',
    ];

    protected function casts(): array
    {
        return [
            'lot_area' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'monthly_rent' => 'decimal:2',
            'annual_escalation' => 'decimal:2',
            'escalation_start_date' => 'date',
            'pretermination_date' => 'date',
            'renewal_end_date' => 'date',
            'renewal_draft' => 'array',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function linkedSites(): HasMany
    {
        return $this->hasMany(Site::class, 'current_lease_id');
    }

    public function activeDealerSites(): HasMany
    {
        return $this->linkedSites()
            ->where('dealer_operational_status', Site::DEALER_STATUS_ACTIVE)
            ->whereHas('dealerApplication');
    }

    public function files(): HasMany
    {
        return $this->hasMany(SiteFile::class, 'site_lease_id')->orderByDesc('id');
    }

    public function priorTerms(): HasMany
    {
        return $this->hasMany(SiteLeaseTerm::class)->latest('id');
    }

    public function termSnapshot(): array
    {
        return array_replace($this->only(self::TERM_FIELDS), [
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'escalation_start_date' => $this->escalation_start_date?->toDateString(),
            'pretermination_date' => $this->pretermination_date?->toDateString(),
        ]);
    }

    public function leaseContractFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'lease_contract_file_id');
    }

    public function taxDeclarationFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'tax_declaration_file_id');
    }

    public function rptFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'rpt_file_id');
    }

    public function sitePlanFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'site_plan_file_id');
    }

    public function preterminationFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'pretermination_file_id');
    }
}
