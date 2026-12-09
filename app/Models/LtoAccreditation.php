<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LtoAccreditation extends Model
{
    public const RENEWAL_NOTICE_DAYS = 60;

    protected $fillable = ['site_id', 'accreditation_number', 'expires_on'];

    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function inventoryTask(): HasOne
    {
        return $this->hasOne(LtoInventoryTask::class);
    }

    public function scopeDueForRenewal(Builder $query, CarbonInterface $today): Builder
    {
        $afterNoticeWindow = $today->copy()->addDays(self::RENEWAL_NOTICE_DAYS + 1)->toDateString();

        return $query->whereHas('site')->where('expires_on', '<', $afterNoticeWindow);
    }
}
