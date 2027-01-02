<?php

namespace Tests\Unit\Dnd;

use App\Services\Dnd\ComplianceReportPdfExporter;
use App\Services\Dnd\ComplianceReportXlsxExporter;
use Carbon\CarbonImmutable;
use Tests\TestCase;
use ZipArchive;

class ComplianceReportExportersTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function sampleRows(): array
    {
        return [
            [
                'id' => 1,
                'dealer' => '=CMD|\' /C calc\'!A0', // Formula injection attempt
                'company' => '+AutoNation PH',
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
                'sharedLease' => false,
                'leaseExpiry' => '2027-08-15',
                'remainingValidityDays' => 229,
                'monthlyRent' => 485000.0,
            ],
            [
                'id' => 2,
                'dealer' => 'Cebu Motors',
                'company' => 'Visayas Auto',
                'region' => 'Visayas',
                'city' => 'Cebu City',
                'facilityClass' => '2S',
                'facilityType' => 'Satellite',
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
        ];
    }

    public function test_xlsx_exporter_generates_valid_workbook_with_numeric_cells_unique_sheet_names_and_formula_escaping(): void
    {
        $exporter = new ComplianceReportXlsxExporter;
        $longTitle = 'Very Long Section Title With Invalid / \\ ? * [ ] : Characters Exceeding Thirty One';

        $binary = $exporter->export(
            title: 'DND Compliance Report',
            asOf: CarbonImmutable::parse('2026-12-29', 'Asia/Manila'),
            rows: $this->sampleRows(),
            config: [
                'globalFilters' => [],
                'globalFilterLogic' => 'AND',
                'oneSheetPerSection' => true,
                'includeSummarySheet' => true,
                'sections' => [
                    [
                        'title' => $longTitle,
                        'viewType' => 'matrix',
                        'rowField' => 'region',
                        'colField' => 'none',
                        'matrixValue' => 'sum_rent',
                    ],
                    [
                        'title' => $longTitle, // Duplicate name to test deduplication
                        'viewType' => 'tabular',
                        'groupBy' => 'none',
                        'sortBy' => 'dealer',
                        'sortDir' => 'asc',
                        'tabularColumns' => ['dealer', 'company', 'monthlyRent'],
                    ],
                ],
            ],
        );

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        file_put_contents($tmp, $binary);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmp) === true);

            $workbookXml = $zip->getFromName('xl/workbook.xml');
            $this->assertIsString($workbookXml);

            $dom = new \DOMDocument;
            $dom->loadXML($workbookXml);
            $sheets = $dom->getElementsByTagName('sheet');
            $this->assertSame(3, $sheets->length); // Summary + 2 sections

            $names = [];
            foreach ($sheets as $sheet) {
                $name = $sheet->getAttribute('name');
                $this->assertLessThanOrEqual(31, mb_strlen($name));
                $this->assertDoesNotMatchRegularExpression('/[\\\\\\/?*\\[\\]:]/', $name);
                $names[] = $name;
            }
            $this->assertCount(3, array_unique($names));

            // Check styled workbook includes xl/styles.xml and column widths
            $stylesXml = $zip->getFromName('xl/styles.xml');
            $this->assertIsString($stylesXml);
            $this->assertStringContainsString('0B2447', $stylesXml);

            // Check sheet2 (matrix) has numeric cell t="n" and styled column widths
            $matrixXml = $zip->getFromName('xl/worksheets/sheet2.xml');
            $this->assertStringContainsString('t="n"', $matrixXml);
            $this->assertStringContainsString('485000', $matrixXml);
            $this->assertStringContainsString('<cols>', $matrixXml);

            // Check sheet3 (tabular) escapes formula injection
            $tabularXml = $zip->getFromName('xl/worksheets/sheet3.xml');
            $this->assertStringContainsString("'=CMD", $tabularXml);
            $this->assertStringContainsString("'+AutoNation PH", $tabularXml);

            $zip->close();
        } finally {
            @unlink($tmp);
        }
    }

    public function test_pdf_exporter_generates_valid_pdf_in_landscape_and_portrait_with_all_section_types(): void
    {
        $exporter = new ComplianceReportPdfExporter;
        $config = [
            'globalFilters' => [
                ['field' => 'ownership', 'operator' => 'is_any', 'values' => ['Leased', 'Owned']],
            ],
            'globalFilterLogic' => 'AND',
            'sections' => [
                [
                    'title' => 'Lease Status Matrix',
                    'viewType' => 'matrix',
                    'rowField' => 'region',
                    'colField' => 'leaseStatus',
                    'matrixValue' => 'sum_rent',
                ],
                [
                    'title' => 'Dealers by Region',
                    'viewType' => 'bar',
                    'barCategory' => 'region',
                    'barMetric' => 'count',
                    'barOrientation' => 'horizontal',
                    'barSortBy' => 'value',
                    'barSortDir' => 'desc',
                    'barLimit' => 'all',
                ],
                [
                    'title' => 'Dealer Register',
                    'viewType' => 'tabular',
                    'groupBy' => 'none',
                    'sortBy' => 'dealer',
                    'sortDir' => 'asc',
                    'tabularColumns' => ['dealer', 'company', 'monthlyRent'],
                ],
            ],
        ];

        $landscape = $exporter->export(
            title: 'DND Compliance Report',
            asOf: CarbonImmutable::parse('2026-12-29', 'Asia/Manila'),
            rows: $this->sampleRows(),
            config: $config + ['orientation' => 'landscape'],
        );
        $this->assertStringStartsWith('%PDF-', $landscape);
        $this->assertGreaterThan(1000, strlen($landscape));

        $portrait = $exporter->export(
            title: 'DND Compliance Report',
            asOf: CarbonImmutable::parse('2026-12-29', 'Asia/Manila'),
            rows: $this->sampleRows(),
            config: $config + ['orientation' => 'portrait'],
        );
        $this->assertStringStartsWith('%PDF-', $portrait);
    }
}
