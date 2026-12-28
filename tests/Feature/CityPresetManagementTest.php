<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LocationPreset;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use App\Support\PhilippineLocationPresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CityPresetManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_dnd_users_cannot_manage_city_presets(): void
    {
        $preset = LocationPreset::query()->firstOrFail();

        $this->actingAs(User::factory()->bir()->create());

        $this->postJson(route('dnd.dealer-development.city-presets.store'), [
            'city' => 'New Town',
            'region' => 'South Luzon',
        ])->assertForbidden();

        $this->putJson(route('dnd.dealer-development.city-presets.update', $preset), [
            'city' => 'Renamed Town',
            'region' => 'South Luzon',
        ])->assertForbidden();

        $this->deleteJson(route('dnd.dealer-development.city-presets.destroy'), [
            'ids' => [$preset->id],
        ])->assertForbidden();
    }

    public function test_dnd_can_add_city_preset_and_rejects_invalid_or_duplicate_entries(): void
    {
        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd);
        $store = route('dnd.dealer-development.city-presets.store');

        // Requires both city and valid fixed region.
        $this->postJson($store, ['city' => '', 'region' => ''])
            ->assertJsonValidationErrors(['city', 'region']);

        $this->postJson($store, ['city' => 'San Juan', 'region' => 'Invalid Region'])
            ->assertJsonValidationErrors(['region']);

        // Rejects duplicate of seeded preset (case-insensitive).
        $this->postJson($store, ['city' => '  lipa city  ', 'region' => 'South Luzon'])
            ->assertJsonValidationErrors(['city']);

        // Creates new preset and reflects it in PhilippineLocationPresets.
        $response = $this->postJson($store, [
            'city' => '  Silang  ',
            'region' => 'South Luzon',
        ])->assertCreated()
            ->assertJsonPath('preset.city', 'Silang')
            ->assertJsonPath('preset.region', 'South Luzon')
            ->assertJsonPath('preset.inUse', false);

        $this->assertDatabaseHas('location_presets', [
            'id' => $response->json('preset.id'),
            'city' => 'Silang',
            'normalized_city' => 'silang',
            'region' => 'South Luzon',
        ]);
        $this->assertSame('South Luzon', PhilippineLocationPresets::mappedRegionForCity('Silang'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'location_preset_created',
            'user_id' => $dnd->id,
        ]);
    }

    public function test_dnd_can_rename_and_reassign_region_on_seeded_preset_and_sync_sites_and_leases(): void
    {
        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd);

        $lipa = LocationPreset::query()->where('normalized_city', 'lipa city')->firstOrFail();

        $company = Company::create([
            'legal_name' => 'Test Auto Corp.',
            'legal_address' => '123 Test St.',
            'is_active' => true,
        ]);
        $site = Site::create([
            'reference_code' => 'SITE-TEST-001',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Lipa',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'property_tenure' => Site::TENURE_LEASED,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'facility_hub' => 'Standalone',
            'city' => 'Lipa City',
            'region' => 'South Luzon',
            'status' => 'active',
        ]);
        $lease = SiteLease::create([
            'site_id' => $site->id,
            'site_address' => 'Ayala Highway',
            'city' => 'Lipa City',
            'region' => 'South Luzon',
        ]);

        // Cannot collide with another existing preset.
        $this->putJson(route('dnd.dealer-development.city-presets.update', $lipa), [
            'city' => 'Manila',
            'region' => 'NCR District 1',
        ])->assertJsonValidationErrors(['city']);

        // Updating a seeded preset renames it, updates its region, and syncs sites + leases.
        $this->putJson(route('dnd.dealer-development.city-presets.update', $lipa), [
            'city' => 'Lipa City Proper',
            'region' => 'North Luzon',
        ])->assertOk()
            ->assertJsonPath('old_city', 'Lipa City')
            ->assertJsonPath('preset.city', 'Lipa City Proper')
            ->assertJsonPath('preset.region', 'North Luzon')
            ->assertJsonPath('updated_sites', 1);

        $this->assertSame('Lipa City Proper', $site->fresh()->city);
        $this->assertSame('North Luzon', $site->fresh()->region);
        $this->assertSame('Lipa City Proper', $lease->fresh()->city);
        $this->assertSame('North Luzon', $lease->fresh()->region);
        $this->assertSame('North Luzon', PhilippineLocationPresets::mappedRegionForCity('Lipa City Proper'));
        $this->assertNull(PhilippineLocationPresets::mappedRegionForCity('Lipa City'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'location_preset_updated',
            'user_id' => $dnd->id,
        ]);
    }

    public function test_dnd_can_remove_unused_seeded_presets_but_cannot_remove_presets_in_use(): void
    {
        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd);
        $destroy = route('dnd.dealer-development.city-presets.destroy');

        $alabel = LocationPreset::query()->where('normalized_city', 'alabel')->firstOrFail();
        $boac = LocationPreset::query()->where('normalized_city', 'boac')->firstOrFail();
        $manila = LocationPreset::query()->where('normalized_city', 'manila')->firstOrFail();

        $company = Company::create([
            'legal_name' => 'Manila Motors Corp.',
            'legal_address' => '1 Taft Ave.',
            'is_active' => true,
        ]);
        Site::create([
            'reference_code' => 'SITE-TEST-002',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Manila',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'property_tenure' => Site::TENURE_OWNED,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'facility_hub' => 'Standalone',
            'city' => 'Manila',
            'region' => 'NCR District 1',
            'status' => 'active',
        ]);

        // Removing an in-use preset fails validation.
        $this->deleteJson($destroy, ['ids' => [$manila->id]])
            ->assertJsonValidationErrors(['ids']);
        $this->assertDatabaseHas('location_presets', ['id' => $manila->id]);

        // Removing unused seeded presets succeeds in bulk.
        $this->deleteJson($destroy, ['ids' => [$alabel->id, $boac->id]])
            ->assertNoContent();

        $this->assertDatabaseMissing('location_presets', ['id' => $alabel->id]);
        $this->assertDatabaseMissing('location_presets', ['id' => $boac->id]);
        $this->assertNull(PhilippineLocationPresets::mappedRegionForCity('Alabel'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'location_preset_deleted',
            'user_id' => $dnd->id,
        ]);
    }
}
