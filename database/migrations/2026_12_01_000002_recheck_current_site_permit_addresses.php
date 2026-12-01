<?php

use App\Models\Site;
use App\Models\SitePermit;
use App\Services\PermitsLicenses\PermitAddressComparator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $comparator = new PermitAddressComparator;
        $sites = Site::withoutGlobalScopes()->whereHas('currentPermits', fn ($query) => $query
            ->whereIn('permit_type', SitePermit::ADDRESS_CHECKED_TYPES))->select('id')->lazyById();

        foreach ($sites as $candidate) {
            DB::transaction(function () use ($candidate, $comparator): void {
                $site = Site::withoutGlobalScopes()->lockForUpdate()->find($candidate->id);
                if (! $site) {
                    return;
                }

                $permits = $site->currentPermits()
                    ->whereIn('permit_type', SitePermit::ADDRESS_CHECKED_TYPES)
                    ->lockForUpdate()->get();
                foreach ($permits as $permit) {
                    if ($permit->compared_reference_address !== $site->lease_reference_address) {
                        $permit->update($comparator->recheckAttributes($site->lease_reference_address, $permit->printed_address));
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Old address decisions cannot safely be reconstructed.
    }
};
