<?php

namespace Tests\Unit;

use App\Models\SitePermit;
use App\Services\PermitsLicenses\PermitAddressComparator;
use PHPUnit\Framework\TestCase;

class PermitAddressComparatorTest extends TestCase
{
    private PermitAddressComparator $comparator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comparator = new PermitAddressComparator;
    }

    public function test_exact_case_insensitive_match_is_nonblocking(): void
    {
        $ref = '1520 Paz Mendoza Guazon St., Paco, Manila 1007';
        $printed = '1520 paz mendoza guazon st., paco, manila 1007';

        $result = $this->comparator->compare($ref, $printed);

        $this->assertSame(SitePermit::ADDRESS_MATCHED, $result['status']);
        $this->assertFalse($result['blocking']);
        $this->assertSame($ref, $result['reference_address']);
        $this->assertSame($printed, $result['printed_address']);
    }

    public function test_spacing_only_difference_returns_nonblocking_notice(): void
    {
        $ref = '1520 Paz Mendoza Guazon St., Paco, Manila 1007';
        $printed = '1520  Paz Mendoza Guazon St.,Paco,   Manila  1007';

        $result = $this->comparator->compare($ref, $printed);

        $this->assertSame(SitePermit::ADDRESS_SPACING_NOTICE, $result['status']);
        $this->assertFalse($result['blocking']);
        $this->assertSame($printed, $result['printed_address']);
    }

    public function test_omitted_postal_code_on_one_side_returns_nonblocking_warning(): void
    {
        $refWithZip = '1520 Paz Mendoza Guazon St., Paco, Manila 1007';
        $printedNoZip = '1520 Paz Mendoza Guazon St., Paco, Manila';

        $res1 = $this->comparator->compare($refWithZip, $printedNoZip);
        $this->assertSame(SitePermit::ADDRESS_POSTAL_CODE_WARNING, $res1['status']);
        $this->assertFalse($res1['blocking']);

        $res2 = $this->comparator->compare($printedNoZip, $refWithZip);
        $this->assertSame(SitePermit::ADDRESS_POSTAL_CODE_WARNING, $res2['status']);
        $this->assertFalse($res2['blocking']);
    }

    public function test_conflicting_postal_codes_return_blocking_material_mismatch(): void
    {
        $ref = '1520 Paz Mendoza Guazon St., Paco, Manila 1007';
        $printed = '1520 Paz Mendoza Guazon St., Paco, Manila 1008';

        $result = $this->comparator->compare($ref, $printed);

        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $result['status']);
        $this->assertTrue($result['blocking']);
        $this->assertStringContainsString('conflicting postal codes', $result['message']);
    }

    public function test_differing_street_number_or_barangay_returns_blocking_material_mismatch(): void
    {
        $ref = '1520 Paz Mendoza Guazon St., Brgy. Dolores, San Fernando 2000';

        $differentStreetNo = $this->comparator->compare(
            $ref,
            '1522 Paz Mendoza Guazon St., Brgy. Dolores, San Fernando 2000'
        );
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $differentStreetNo['status']);
        $this->assertTrue($differentStreetNo['blocking']);

        $differentBarangay = $this->comparator->compare(
            $ref,
            '1520 Paz Mendoza Guazon St., Brgy. San Jose, San Fernando 2000'
        );
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $differentBarangay['status']);
        $this->assertTrue($differentBarangay['blocking']);
    }
}
