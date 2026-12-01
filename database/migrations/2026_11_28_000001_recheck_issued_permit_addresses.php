<?php

use App\Models\BusinessPermitApplication;
use App\Models\Site;
use App\Services\PermitsLicenses\PermitAddressComparator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $comparator = new PermitAddressComparator;
        $sites = Site::withoutGlobalScopes()->whereHas('businessPermitApplications', fn ($query) => $query
            ->where('status', BusinessPermitApplication::STATUS_ISSUED))->select('id')->lazyById();

        foreach ($sites as $candidate) {
            DB::transaction(function () use ($candidate, $comparator): void {
                $site = Site::withoutGlobalScopes()->lockForUpdate()->find($candidate->id);
                if (! $site) {
                    return;
                }

                $issued = $site->businessPermitApplications()
                    ->where('status', BusinessPermitApplication::STATUS_ISSUED)
                    ->lockForUpdate()->get();
                foreach ($issued as $permit) {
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
