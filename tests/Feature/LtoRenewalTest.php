<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LtoRenewalTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_uses_recorded_accreditation_expiry_and_includes_both_window_boundaries(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 18:00:00'));
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $company = Company::create(['legal_name' => 'Cebu Dealer Group', 'legal_address' => 'Cebu']);
        foreach ([60, 61, -1, 0] as $days) {
            $site = $this->site($company, 'Dealership '.$days);
            $this->post(route('sales-support.renewals.store'), [
                'site_id' => $site->id,
                'accreditation_number' => 'ACC-DATE-'.$days.'-END',
                'expires_on' => today('Asia/Manila')->addDays($days)->toDateString(),
            ])->assertSessionHasNoErrors()->assertRedirect();
        }

        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $this->get(route('dashboard'))->assertOk()->assertViewHas('expiredCount', 1)->assertViewHas('expiringCount', 2)
            ->assertSee(route('sales-support.renewals.index', ['status' => 'expiring']))
            ->assertSee(route('sales-support.renewals.index', ['status' => 'expired']));
        $this->get(route('sales-support.renewals.index'))->assertOk()
            ->assertSeeTextInOrder(['ACC-DATE--1-END', 'ACC-DATE-0-END', 'ACC-DATE-60-END'])
            ->assertDontSeeText('ACC-DATE-61-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'expired']))->assertOk()
            ->assertSeeText('ACC-DATE--1-END')->assertDontSeeText('ACC-DATE-0-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'expiring', 'search' => 'DATE-60']))->assertOk()
            ->assertSeeText('ACC-DATE-60-END')->assertDontSeeText('ACC-DATE--1-END')->assertDontSeeText('ACC-DATE-0-END');
        $this->travel(1)->day();
        $this->get(route('sales-support.renewals.index'))->assertOk()->assertSeeText('ACC-DATE-61-END');
    }

    public function test_historical_entry_accepts_an_unknown_number_and_protects_an_existing_site_record(): void
    {
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $company = Company::create(['legal_name' => 'Metro Dealer Group', 'legal_address' => 'Manila']);
        $site = $this->site($company, 'Manila Dealer');
        $store = route('sales-support.renewals.store');
        $this->post($store, ['site_id' => $site->id, 'expires_on' => 'invalid'])
            ->assertSessionHasErrors('expires_on');
        $this->post($store, ['site_id' => $site->id + 1, 'expires_on' => today()->toDateString()])
            ->assertSessionHasErrors('site_id');
        $this->post($store, ['site_id' => $site->id, 'expires_on' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post($store, ['site_id' => $site->id, 'accreditation_number' => 'OTHER', 'expires_on' => today()->addYear()->toDateString()])
            ->assertSessionHasErrors('site_id');
        $this->assertDatabaseHas('lto_accreditations', ['site_id' => $site->id, 'accreditation_number' => null]);
        $this->assertDatabaseCount('lto_accreditations', 1);
    }

    public function test_renewal_register_requires_active_sales_support_access_and_feature(): void
    {
        $index = route('sales-support.renewals.index');
        $store = route('sales-support.renewals.store');
        $this->get($index)->assertRedirect(route('login'));
        $this->post($store)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->dnd()->create())->post($store)->assertForbidden();
        config(['compliance.features.sales_support' => false]);
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $this->get($index)->assertNotFound();
        $this->post($store)->assertNotFound();
    }

    private function site(Company $company, string $name): Site
    {
        return Site::create([
            'company_id' => $company->id,
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => $name,
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
        ]);
    }
}
