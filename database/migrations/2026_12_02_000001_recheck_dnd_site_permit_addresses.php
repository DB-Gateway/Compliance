<?php

use App\Models\Site;
use App\Services\PermitsLicenses\PermitAddressComparator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sites = Site::withoutGlobalScopes()->whereHas('dealerApplication')->select('id')->lazyById();
        foreach ($sites as $candidate) {
            DB::transaction(function () use ($candidate): void {
                $site = Site::withoutGlobalScopes()->lockForUpdate()->find($candidate->id);
                if ($site) {
                    app(PermitAddressComparator::class)->recheckSite($site);
                }
            }, 3);
        }
    }

    public function down(): void
    {
        // Superseded address comparisons cannot be restored safely.
    }
};
