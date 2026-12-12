<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LtoAccreditation extends Model
{
    public const RENEWAL_NOTICE_DAYS = 60;

    protected $fillable = ['site_id', 'accreditation_number', 'expires_on', 'completed_renewal_cycle'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'completed_renewal_cycle' => 'integer'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function inventoryTask(int $cycle = 1): HasOne
    {
        return $this->hasOne(LtoInventoryTask::class)->where('renewal_cycle', $cycle);
    }

    public function inventoryTasks(): HasMany
    {
        return $this->hasMany(LtoInventoryTask::class);
    }

    public function nextRenewalCycle(): int
    {
        return $this->completed_renewal_cycle + 1;
    }

    public function isDueForRenewal(): bool
    {
        return $this->expires_on->toDateString() <= today(config('compliance.sla.timezone'))->addDays(self::RENEWAL_NOTICE_DAYS)->toDateString();
    }

    public function defaultRenewalCycle(bool $nextStarted): int
    {
        return $nextStarted || $this->isDueForRenewal()
            ? $this->nextRenewalCycle()
            : max(1, $this->completed_renewal_cycle);
    }

    public function scopeDueForRenewal(Builder $query, CarbonInterface $today): Builder
    {
        $afterNoticeWindow = $today->copy()->addDays(self::RENEWAL_NOTICE_DAYS + 1)->toDateString();

        return $query->whereHas('site')->where('expires_on', '<', $afterNoticeWindow);
    }
}
