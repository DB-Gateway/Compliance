<?php

namespace App\Services\PermitsLicenses;

use App\Models\SitePermit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SitePermitVersionPolicy
{
    /** @param Collection<int, SitePermit> $currentPermits */
    public static function ensureExpiryCanReplaceCurrent(?string $expiry, Collection $currentPermits): void
    {
        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString();
        if ($expiry !== null && CarbonImmutable::parse($expiry)->toDateString() < $today
            && $currentPermits->contains(fn (SitePermit $permit) => $permit->expiry_date !== null && $permit->expiry_date->toDateString() >= $today)) {
            throw ValidationException::withMessages([
                'expiry_date' => 'An expired document cannot replace the current valid document.',
            ]);
        }
    }
}
