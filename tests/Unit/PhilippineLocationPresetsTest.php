<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Support\PhilippineLocationPresets;
use Tests\TestCase;

class PhilippineLocationPresetsTest extends TestCase
{
    public function test_all_nine_fixed_regions_are_present_and_mapped(): void
    {
        $this->assertSame(array_keys(Site::REGIONS), array_keys(PhilippineLocationPresets::PRESETS_BY_REGION));
        $this->assertSame('NCR District 1', PhilippineLocationPresets::mappedRegionForCity('Manila'));
        $this->assertSame('NCR District 4', PhilippineLocationPresets::mappedRegionForCity('  paraÑaque city  '));
        $this->assertSame('North Luzon', PhilippineLocationPresets::mappedRegionForCity('San Fernando City (Pampanga)'));
        $this->assertSame('South Luzon', PhilippineLocationPresets::mappedRegionForCity('Lipa City'));
        $this->assertSame('Visayas', PhilippineLocationPresets::mappedRegionForCity('Cebu City'));
        $this->assertSame('North Mindanao', PhilippineLocationPresets::mappedRegionForCity('Cagayan de Oro-Kauswagan'));
        $this->assertSame('South Mindanao', PhilippineLocationPresets::mappedRegionForCity('Davao City'));
        $this->assertNull(PhilippineLocationPresets::mappedRegionForCity('Custom Municipality'));
        $this->assertNull(PhilippineLocationPresets::mappedRegionForCity(''));
    }

    public function test_options_returns_sorted_city_region_pairs(): void
    {
        $options = PhilippineLocationPresets::options();

        $this->assertNotEmpty($options);
        $this->assertSame('Alabel', $options[0]['city']);
        $this->assertSame('South Mindanao', $options[0]['region']);
        $this->assertSame('Zamboanga City', $options[array_key_last($options)]['city']);
        $this->assertSame('North Mindanao', $options[array_key_last($options)]['region']);
    }
}
