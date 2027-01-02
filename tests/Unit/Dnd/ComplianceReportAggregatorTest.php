<?php

namespace Tests\Unit\Dnd;

use App\Services\Dnd\ComplianceReportAggregator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ComplianceReportAggregatorTest extends TestCase
{
    private ComplianceReportAggregator $aggregator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aggregator = new ComplianceReportAggregator;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sampleRows(): array
    {
        return [
            [
                'id' => 1,
                'dealer' => 'Metro Auto Makati',
                'company' => 'AutoNation PH',
                'region' => 'NCR District 1',
                'city' => 'Makati City',
                'facilityClass' => '3S',
                'facilityType' => 'Main Facility',
                'facilityHub' => 'Hub A',
                'ownership' => 'Leased',
                'dealerStatus' => 'Active',
                'applicationStatus' => 'Completed',
                'currentStage' => 'Project Plan',
                'leaseId' => 101,
                'leaseStatus' => 'Active',
                'renewalIntent' => 'Renew Lease',
                'expiryWindow' => '≤ 12 mos',
                'leaseTermBand' => '5+ yrs',
                'preTerminated' => false,
                'sharedLease' => true,
                'leaseExpiry' => '2027-08-15',
                'remainingValidityDays' => 229,
                'monthlyRent' => 500000.0,
            ],
            [
                'id' => 2,
                'dealer' => 'Metro Auto Makati Satellite',
                'company' => 'AutoNation PH',
                'region' => 'NCR District 1',
                'city' => 'Makati City',
                'facilityClass' => '1S',
                'facilityType' => 'Satellite',
                'facilityHub' => 'Hub A',
                'ownership' => 'Leased',
                'dealerStatus' => 'Active',
                'applicationStatus' => 'Completed',
                'currentStage' => 'Project Plan',
                'leaseId' => 101, // Shared lease with row 1!
                'leaseStatus' => 'Active',
                'renewalIntent' => 'Renew Lease',
                'expiryWindow' => '≤ 12 mos',
                'leaseTermBand' => '5+ yrs',
                'preTerminated' => false,
                'sharedLease' => true,
                'leaseExpiry' => '2027-08-15',
                'remainingValidityDays' => 229,
                'monthlyRent' => 500000.0,
            ],
            [
                'id' => 3,
                'dealer' => 'Cebu Motors',
                'company' => 'Visayas Auto',
                'region' => 'Visayas',
                'city' => 'Cebu City',
                'facilityClass' => '3S',
                'facilityType' => 'Main Facility',
                'facilityHub' => 'Standalone',
                'ownership' => 'Owned',
                'dealerStatus' => 'Active',
                'applicationStatus' => 'Pending',
                'currentStage' => 'Site Details',
                'leaseId' => null,
                'leaseStatus' => 'Not available',
                'renewalIntent' => null,
                'expiryWindow' => null,
                'leaseTermBand' => null,
                'preTerminated' => false,
                'sharedLease' => false,
                'leaseExpiry' => null,
                'remainingValidityDays' => null,
                'monthlyRent' => null,
            ],
            [
                'id' => 4,
                'dealer' => 'Davao Motors',
                'company' => 'Mindanao Auto',
                'region' => 'South Mindanao',
                'city' => 'Davao City',
                'facilityClass' => '2S',
                'facilityType' => 'Main Facility',
                'facilityHub' => 'Standalone',
                'ownership' => 'Leased',
                'dealerStatus' => 'Active',
                'applicationStatus' => 'Completed',
                'currentStage' => 'Project Plan',
                'leaseId' => 202,
                'leaseStatus' => 'Expiring',
                'renewalIntent' => 'End Lease',
                'expiryWindow' => '≤ 3 mos',
                'leaseTermBand' => '1–3 yrs',
                'preTerminated' => true,
                'sharedLease' => false,
                'leaseExpiry' => '2027-02-01',
                'remainingValidityDays' => 34,
                'monthlyRent' => 200000.0,
            ],
        ];
    }

    public function test_deduplicates_shared_leases_across_matrix_bar_and_tabular(): void
    {
        $rows = $this->sampleRows();

        // Matrix: rowField = region, colField = none, matrixValue = lease_count
        $leaseCountMatrix = $this->aggregator->aggregateMatrix($rows, [
            'viewType' => 'matrix',
            'rowField' => 'region',
            'colField' => 'none',
            'matrixValue' => 'lease_count',
        ]);

        // NCR District 1 has 2 dealers sharing leaseId 101 => lease_count = 1
        $ncrRow = collect($leaseCountMatrix['rows'])->firstWhere('key', 'NCR District 1');
        $this->assertSame(1, $ncrRow['total']);
        // Visayas has 1 Owned site (leaseId null) => lease_count = 0
        $visayasRow = collect($leaseCountMatrix['rows'])->firstWhere('key', 'Visayas');
        $this->assertSame(0, $visayasRow['total']);
        // Grand total unique leases = 2 (101 and 202)
        $this->assertSame(2, $leaseCountMatrix['grandTotal']);

        // Matrix: sum_rent deduplicates leaseId 101 (500k) + leaseId 202 (200k) = 700k
        $sumRentMatrix = $this->aggregator->aggregateMatrix($rows, [
            'viewType' => 'matrix',
            'rowField' => 'region',
            'colField' => 'none',
            'matrixValue' => 'sum_rent',
        ]);
        $ncrRentRow = collect($sumRentMatrix['rows'])->firstWhere('key', 'NCR District 1');
        $this->assertSame(500000.0, $ncrRentRow['total']);
        $this->assertSame(700000.0, $sumRentMatrix['grandTotal']);

        // Matrix: avg_rent excludes Owned (null rent) and deduplicates leaseId 101 => (500k + 200k) / 2 = 350k
        $avgRentMatrix = $this->aggregator->aggregateMatrix($rows, [
            'viewType' => 'matrix',
            'rowField' => 'ownership',
            'colField' => 'none',
            'matrixValue' => 'avg_rent',
        ]);
        $leasedAvg = collect($avgRentMatrix['rows'])->firstWhere('key', 'Leased');
        $ownedAvg = collect($avgRentMatrix['rows'])->firstWhere('key', 'Owned');
        $this->assertSame(350000.0, $leasedAvg['total']);
        $this->assertNull($ownedAvg['total']);
        $this->assertSame(350000.0, $avgRentMatrix['grandTotal']);

        // Tabular totals deduplicate rent by leaseId
        $tabular = $this->aggregator->aggregateTabular($rows, [
            'viewType' => 'tabular',
            'groupBy' => 'none',
            'sortBy' => 'dealer',
            'sortDir' => 'asc',
            'tabularColumns' => ['company', 'monthlyRent'],
        ]);
        $this->assertSame('dealer', $tabular['columns'][0]);
        $this->assertSame(4, $tabular['totals']['rowCount']);
        $this->assertSame(2, $tabular['totals']['uniqueLeaseCount']);
        $this->assertSame(700000.0, $tabular['totals']['totalMonthlyRent']);
    }

    public function test_filters_with_and_or_logic_and_boolean_matching(): void
    {
        $rows = $this->sampleRows();

        // Boolean string matching ("Yes" / "No")
        $shared = $this->aggregator->filterRows($rows, [
            ['field' => 'sharedLease', 'operator' => 'is_any', 'values' => ['Yes']],
        ], 'AND');
        $this->assertCount(2, $shared);

        $preTerm = $this->aggregator->filterRows($rows, [
            ['field' => 'preTerminated', 'operator' => 'is_any', 'values' => [true]],
        ], 'AND');
        $this->assertCount(1, $preTerm);
        $this->assertSame(4, $preTerm[0]['id']);

        // OR logic
        $orFiltered = $this->aggregator->filterRows($rows, [
            ['field' => 'region', 'operator' => 'is_any', 'values' => ['Visayas']],
            ['field' => 'leaseStatus', 'operator' => 'is_any', 'values' => ['Expiring']],
        ], 'OR');
        $this->assertCount(2, $orFiltered);

        // is_none operator
        $noneFiltered = $this->aggregator->filterRows($rows, [
            ['field' => 'ownership', 'operator' => 'is_none', 'values' => ['Owned']],
        ], 'AND');
        $this->assertCount(3, $noneFiltered);
    }

    public function test_rejects_forbidden_keys_and_invalid_checkmark_metric(): void
    {
        foreach (['lessor', 'permitCompliance', 'document'] as $forbidden) {
            try {
                $this->aggregator->validateConfig([
                    'globalFilters' => [
                        ['field' => $forbidden, 'operator' => 'is_any', 'values' => ['Foo']],
                    ],
                    'globalFilterLogic' => 'AND',
                    'sections' => [
                        [
                            'viewType' => 'matrix',
                            'rowField' => 'region',
                            'colField' => 'none',
                            'matrixValue' => 'count',
                        ],
                    ],
                ]);
                $this->fail("Expected ValidationException for forbidden key {$forbidden}");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        $this->expectException(ValidationException::class);
        $this->aggregator->validateConfig([
            'globalFilters' => [],
            'globalFilterLogic' => 'AND',
            'sections' => [
                [
                    'viewType' => 'matrix',
                    'rowField' => 'region',
                    'colField' => 'leaseStatus',
                    'matrixValue' => 'checkmark',
                ],
            ],
        ]);
    }

    public function test_sanitizes_legacy_configs_with_warnings_and_locks_dealer_column(): void
    {
        $result = $this->aggregator->sanitizeConfig([
            'schemaVersion' => 1,
            'globalFilters' => [
                ['field' => 'lessor', 'operator' => 'is_any', 'values' => ['ABC']],
                ['field' => 'dealerStatus', 'operator' => 'is_any', 'values' => ['Active']],
                ['field' => 'region', 'operator' => 'is_any', 'values' => ['NCR District 1']],
            ],
            'globalFilterLogic' => 'AND',
            'sections' => [
                [
                    'viewType' => 'matrix',
                    'rowField' => 'permitCompliance',
                    'colField' => 'none',
                    'matrixValue' => 'checkmark',
                ],
                [
                    'viewType' => 'tabular',
                    'groupBy' => 'none',
                    'sortBy' => 'dealer',
                    'sortDir' => 'asc',
                    'tabularColumns' => ['company', 'document', 'dealer', 'monthlyRent'],
                ],
            ],
        ], dealerStatusEnabled: false);

        $this->assertNotEmpty($result['warnings']);
        $this->assertCount(1, $result['config']['globalFilters']);
        $this->assertSame('region', $result['config']['globalFilters'][0]['field']);
        $this->assertSame('dealer', $result['config']['sections'][0]['rowField']);
        $this->assertSame('checkmark', $result['config']['sections'][0]['matrixValue']);
        $this->assertSame(['dealer', 'company', 'monthlyRent'], $result['config']['sections'][1]['tabularColumns']);
    }

    public function test_matrix_columns_include_canonical_default_options_even_when_empty(): void
    {
        $rows = [
            [
                'id' => 1,
                'dealer' => 'Alpha',
                'region' => 'NCR District 1',
                'dealerStatus' => 'Active',
                'facilityClass' => '3S',
                'leaseId' => 10,
                'monthlyRent' => 100000.0,
                'remainingValidityDays' => 100,
            ],
        ];

        $statusMatrix = $this->aggregator->aggregateMatrix($rows, [
            'viewType' => 'matrix',
            'rowField' => 'region',
            'colField' => 'dealerStatus',
            'matrixValue' => 'count',
        ]);
        $this->assertSame(['Active', 'Closed'], $statusMatrix['columns']);
        $this->assertSame(1, $statusMatrix['rows'][0]['cells']['Active']);
        $this->assertSame(0, $statusMatrix['rows'][0]['cells']['Closed']);

        $classMatrix = $this->aggregator->aggregateMatrix($rows, [
            'viewType' => 'matrix',
            'rowField' => 'region',
            'colField' => 'facilityClass',
            'matrixValue' => 'count',
        ]);
        $this->assertSame(
            ['3S', '2S', '1S', 'Mall Inline', 'Car Display only', 'Service only', 'Stock Yard'],
            $classMatrix['columns']
        );
    }
}
