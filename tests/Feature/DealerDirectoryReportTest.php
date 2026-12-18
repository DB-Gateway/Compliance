<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealerDirectoryReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_and_lto_lists_show_sortable_dealer_status_and_report_controls(): void
    {
        $permits = User::factory()->permitsLicenses()->create();
        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $company = Company::create(['legal_name' => 'Dealer Group', 'legal_address' => 'Manila']);
        foreach (['Active', 'Closed'] as $status) {
            $site = Site::create([
                'reference_code' => 'SITE-'.$status,
                'operating_name' => $status.' Dealership',
                'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
                'company_id' => $company->id,
            ]);
            $site->dealer_operational_status = strtolower($status);
            $site->save();
            $dealer = DealerApplication::create([
                'site_id' => $site->id, 'reference_code' => 'DEALER-'.$status, 'status' => 'incomplete',
            ]);
            LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2027-12-31']);
            LtoDraftItem::create([
                'user_id' => $sales->id, 'reference' => $dealer->reference_code, 'item_key' => 'confirmation',
                'fields' => [], 'files' => [], 'version' => 1,
            ]);
        }

        foreach ([
            'permits-licenses.dealer-compliance.index' => $permits,
            'sales-support.applications.index' => $sales,
            'sales-support.renewals.index' => $sales,
        ] as $route => $user) {
            $this->actingAs($user)->get(route($route, ['sort_by' => 'dealer_status', 'sort' => 'desc']))
                ->assertOk()->assertSee('Export Report')
                ->assertSeeInOrder([
                    'Select all visible records', 'Dealer Status', 'Select Closed Dealership', 'Select Active Dealership',
                ], false)
                ->assertDontSee('data-label="Reference"', false)
                ->assertDontSee('data-label="Site Reference"', false);
        }
    }
}
