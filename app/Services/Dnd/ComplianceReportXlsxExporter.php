<?php

namespace App\Services\Dnd;

use Carbon\CarbonImmutable;
use RuntimeException;
use XMLWriter;
use ZipArchive;

final class ComplianceReportXlsxExporter
{
    private const STYLE_DEFAULT = 0;

    private const STYLE_TITLE = 1;

    private const STYLE_SUBTITLE = 2;

    private const STYLE_HEADER_LEFT = 3;

    private const STYLE_HEADER_RIGHT = 4;

    private const STYLE_BODY_LEFT = 5;

    private const STYLE_BODY_LEFT_ALT = 6;

    private const STYLE_BODY_INT = 7;

    private const STYLE_BODY_INT_ALT = 8;

    private const STYLE_BODY_CURRENCY = 9;

    private const STYLE_BODY_CURRENCY_ALT = 10;

    private const STYLE_GROUP = 11;

    private const STYLE_TOTAL_LEFT = 12;

    private const STYLE_TOTAL_INT = 13;

    private const STYLE_TOTAL_CURRENCY = 14;

    private const STYLE_SECTION_BANNER = 15;

    private const STYLE_KV_LABEL = 16;

    public function __construct(
        private readonly ComplianceReportAggregator $aggregator = new ComplianceReportAggregator,
    ) {}

    /**
     * Generate a styled .xlsx workbook binary string.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $config
     */
    public function export(string $title, CarbonImmutable $asOf, array $rows, array $config): string
    {
        $globalFilters = is_array($config['globalFilters'] ?? null) ? $config['globalFilters'] : [];
        $globalLogic = (string) ($config['globalFilterLogic'] ?? 'AND');
        $baseRows = $this->aggregator->filterRows($rows, $globalFilters, $globalLogic);

        $oneSheetPerSection = (bool) ($config['oneSheetPerSection'] ?? true);
        $includeSummary = (bool) ($config['includeSummarySheet'] ?? true);
        $sections = is_array($config['sections'] ?? null) ? $config['sections'] : [];

        $sheets = [];
        $usedNames = [];

        if ($includeSummary) {
            $sheets[] = [
                'name' => $this->uniqueSheetName('Summary', $usedNames),
                'spec' => $this->buildSummarySheet($title, $asOf, $baseRows, $globalFilters, $globalLogic, $sections),
            ];
        }

        if ($oneSheetPerSection) {
            foreach ($sections as $idx => $section) {
                $secRows = $this->aggregator->filterRows(
                    $baseRows,
                    is_array($section['filters'] ?? null) ? $section['filters'] : [],
                    (string) ($section['filterLogic'] ?? 'AND'),
                );
                $secTitle = trim((string) ($section['title'] ?? '')) ?: 'Section '.($idx + 1);
                $sheets[] = [
                    'name' => $this->uniqueSheetName($secTitle, $usedNames),
                    'spec' => $this->buildSectionSheet($title, $asOf, $section, $secRows, $secTitle),
                ];
            }
        } else {
            $sheets[] = [
                'name' => $this->uniqueSheetName('Report', $usedNames),
                'spec' => $this->buildCombinedSheet($title, $asOf, $baseRows, $sections),
            ];
        }

        if ($sheets === []) {
            $sheets[] = [
                'name' => $this->uniqueSheetName('Report', $usedNames),
                'spec' => [
                    'rows' => [
                        $this->bannerRow($title, self::STYLE_TITLE, 28),
                        $this->bannerRow("As of {$asOf->format('M j, Y')} (Asia/Manila)", self::STYLE_SUBTITLE, 20),
                    ],
                    'freezeRow' => 0,
                ],
            ];
        }

        return $this->packageWorkbook($sheets);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $globalFilters
     * @param  list<array<string, mixed>>  $sections
     * @return array{rows: list<array<string, mixed>>, freezeRow: int}
     */
    private function buildSummarySheet(
        string $title,
        CarbonImmutable $asOf,
        array $rows,
        array $globalFilters,
        string $globalLogic,
        array $sections,
    ): array {
        $tabular = $this->aggregator->aggregateTabular($rows, ['tabularColumns' => ['dealer']]);

        $out = [
            $this->bannerRow($title, self::STYLE_TITLE, 28, 3),
            $this->bannerRow("Gateway Compliance Management System · DND Reports · As of {$asOf->format('M j, Y')} (Asia/Manila)", self::STYLE_SUBTITLE, 20, 3),
            $this->spacerRow(),
            $this->kvRow('Report Overview', '', self::STYLE_SECTION_BANNER, self::STYLE_SECTION_BANNER, 22, 3),
            $this->kvRow('Evaluation Date', "{$asOf->format('M j, Y')} (Asia/Manila)", self::STYLE_KV_LABEL, self::STYLE_BODY_LEFT),
            $this->kvRow('Matched Dealers', $tabular['totals']['rowCount'], self::STYLE_KV_LABEL, self::STYLE_BODY_INT),
            $this->kvRow('Unique Active Leases', $tabular['totals']['uniqueLeaseCount'], self::STYLE_KV_LABEL, self::STYLE_BODY_INT),
            $this->kvRow(
                'Total Current Monthly Rent (PHP)',
                $tabular['totals']['totalMonthlyRent'] ?? 'N/A',
                self::STYLE_KV_LABEL,
                $tabular['totals']['totalMonthlyRent'] !== null ? self::STYLE_BODY_CURRENCY : self::STYLE_BODY_LEFT,
            ),
            $this->kvRow('Global Filter Logic', $globalLogic, self::STYLE_KV_LABEL, self::STYLE_BODY_LEFT),
            $this->kvRow('Active Global Filters', count($globalFilters), self::STYLE_KV_LABEL, self::STYLE_BODY_INT),
            $this->spacerRow(),
            [
                'height' => 22,
                'cells' => [
                    ['value' => '#', 'style' => self::STYLE_HEADER_RIGHT],
                    ['value' => 'View Type', 'style' => self::STYLE_HEADER_LEFT],
                    ['value' => 'Section Title', 'style' => self::STYLE_HEADER_LEFT],
                ],
            ],
        ];

        foreach ($sections as $idx => $section) {
            $alt = $idx % 2 === 1;
            $out[] = [
                'height' => 19,
                'cells' => [
                    ['value' => $idx + 1, 'style' => $alt ? self::STYLE_BODY_INT_ALT : self::STYLE_BODY_INT],
                    ['value' => strtoupper((string) ($section['viewType'] ?? 'matrix')), 'style' => $alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT],
                    ['value' => (string) ($section['title'] ?? 'Section '.($idx + 1)), 'style' => $alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT],
                ],
            ];
        }

        return ['rows' => $out, 'freezeRow' => 0];
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, freezeRow: int}
     */
    private function buildSectionSheet(string $reportTitle, CarbonImmutable $asOf, array $section, array $rows, string $secTitle): array
    {
        $body = $this->buildSectionRows($section, $rows);
        $colSpan = max(2, $body['colCount']);

        $out = [
            $this->bannerRow($secTitle, self::STYLE_TITLE, 26, $colSpan),
            $this->bannerRow("{$reportTitle} · As of {$asOf->format('M j, Y')} (Asia/Manila)", self::STYLE_SUBTITLE, 19, $colSpan),
            $this->spacerRow(),
            ...$body['rows'],
        ];

        // Freeze after table header row (row 4 = title, subtitle, spacer, header)
        return ['rows' => $out, 'freezeRow' => 4];
    }

    /**
     * @param  list<array<string, mixed>>  $baseRows
     * @param  list<array<string, mixed>>  $sections
     * @return array{rows: list<array<string, mixed>>, freezeRow: int}
     */
    private function buildCombinedSheet(string $title, CarbonImmutable $asOf, array $baseRows, array $sections): array
    {
        $maxCols = 4;
        $builtSections = [];

        foreach ($sections as $idx => $section) {
            $secRows = $this->aggregator->filterRows(
                $baseRows,
                is_array($section['filters'] ?? null) ? $section['filters'] : [],
                (string) ($section['filterLogic'] ?? 'AND'),
            );
            $secTitle = trim((string) ($section['title'] ?? '')) ?: 'Section '.($idx + 1);
            $built = $this->buildSectionRows($section, $secRows);
            $maxCols = max($maxCols, $built['colCount']);
            $builtSections[] = ['title' => $secTitle, 'rows' => $built['rows']];
        }

        $out = [
            $this->bannerRow($title, self::STYLE_TITLE, 28, $maxCols),
            $this->bannerRow("As of {$asOf->format('M j, Y')} (Asia/Manila)", self::STYLE_SUBTITLE, 20, $maxCols),
            $this->spacerRow(),
        ];

        foreach ($builtSections as $item) {
            $out[] = $this->bannerRow($item['title'], self::STYLE_SECTION_BANNER, 22, $maxCols);
            array_push($out, ...$item['rows']);
            $out[] = $this->spacerRow();
        }

        return ['rows' => $out, 'freezeRow' => 0];
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, colCount: int}
     */
    private function buildSectionRows(array $section, array $rows): array
    {
        $viewType = (string) ($section['viewType'] ?? 'matrix');

        if ($viewType === 'matrix') {
            $data = $this->aggregator->aggregateMatrix($rows, $section);
            $hasCols = $data['colField'] !== 'none';
            $metric = (string) $data['metric'];
            $isCurrency = in_array($metric, ['sum_rent', 'avg_rent'], true);

            $headerCells = [
                ['value' => ComplianceReportAggregator::FIELD_LABELS[$data['rowField']] ?? $data['rowField'], 'style' => self::STYLE_HEADER_LEFT],
            ];
            if ($hasCols) {
                foreach ($data['columns'] as $col) {
                    $headerCells[] = ['value' => $col, 'style' => self::STYLE_HEADER_RIGHT];
                }
            }
            $headerCells[] = ['value' => 'Total', 'style' => self::STYLE_HEADER_RIGHT];

            $out = [['height' => 22, 'cells' => $headerCells]];
            foreach ($data['rows'] as $rIdx => $row) {
                $alt = $rIdx % 2 === 1;
                $numStyle = $isCurrency
                    ? ($alt ? self::STYLE_BODY_CURRENCY_ALT : self::STYLE_BODY_CURRENCY)
                    : ($alt ? self::STYLE_BODY_INT_ALT : self::STYLE_BODY_INT);

                $cells = [
                    ['value' => $row['key'], 'style' => $alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT],
                ];
                if ($hasCols) {
                    foreach ($data['columns'] as $col) {
                        $val = $row['cells'][$col] ?? null;
                        $cells[] = ['value' => $val, 'style' => is_numeric($val) ? $numStyle : ($alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT)];
                    }
                }
                $totVal = $row['total'];
                $cells[] = ['value' => $totVal, 'style' => is_numeric($totVal) ? $numStyle : ($alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT)];
                $out[] = ['height' => 19, 'cells' => $cells];
            }

            $totNumStyle = $isCurrency ? self::STYLE_TOTAL_CURRENCY : self::STYLE_TOTAL_INT;
            $totalCells = [['value' => 'Total', 'style' => self::STYLE_TOTAL_LEFT]];
            if ($hasCols) {
                foreach ($data['columns'] as $col) {
                    $val = $data['colTotals'][$col] ?? null;
                    $totalCells[] = ['value' => $val, 'style' => is_numeric($val) ? $totNumStyle : self::STYLE_TOTAL_LEFT];
                }
            }
            $grand = $data['grandTotal'];
            $totalCells[] = ['value' => $grand, 'style' => is_numeric($grand) ? $totNumStyle : self::STYLE_TOTAL_LEFT];
            $out[] = ['height' => 21, 'cells' => $totalCells];

            return ['rows' => $out, 'colCount' => count($headerCells)];
        }

        if ($viewType === 'bar') {
            $data = $this->aggregator->aggregateBar($rows, $section);
            $metric = (string) $data['metric'];
            $isCurrency = in_array($metric, ['sum_rent', 'avg_rent'], true);
            $metricLabels = [
                'count' => 'Dealer Count',
                'lease_count' => 'Unique Leases',
                'sum_rent' => 'Total Monthly Rent (PHP)',
                'avg_rent' => 'Average Monthly Rent (PHP)',
                'avg_validity' => 'Avg Remaining Validity (Days)',
            ];

            $out = [[
                'height' => 22,
                'cells' => [
                    ['value' => ComplianceReportAggregator::FIELD_LABELS[$data['categoryField']] ?? $data['categoryField'], 'style' => self::STYLE_HEADER_LEFT],
                    ['value' => $metricLabels[$metric] ?? strtoupper($metric), 'style' => self::STYLE_HEADER_RIGHT],
                ],
            ]];

            foreach ($data['items'] as $idx => $item) {
                $alt = $idx % 2 === 1;
                $valStyle = $isCurrency
                    ? ($alt ? self::STYLE_BODY_CURRENCY_ALT : self::STYLE_BODY_CURRENCY)
                    : ($alt ? self::STYLE_BODY_INT_ALT : self::STYLE_BODY_INT);
                $out[] = [
                    'height' => 19,
                    'cells' => [
                        ['value' => $item['category'], 'style' => $alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT],
                        ['value' => $item['value'], 'style' => is_numeric($item['value']) ? $valStyle : ($alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT)],
                    ],
                ];
            }

            return ['rows' => $out, 'colCount' => 2];
        }

        // Tabular (supports grouping + subtotals + grand total)
        $data = $this->aggregator->aggregateTabular($rows, $section);
        $cols = $data['columns'];
        $colCount = count($cols);
        $groupBy = (string) ($data['groupBy'] ?? 'none');
        $showTotals = (bool) ($section['showTotals'] ?? true);

        $headerCells = [];
        foreach ($cols as $col) {
            $isNum = in_array($col, ['monthlyRent', 'remainingValidityDays'], true);
            $headerCells[] = [
                'value' => ComplianceReportAggregator::FIELD_LABELS[$col] ?? $col,
                'style' => $isNum ? self::STYLE_HEADER_RIGHT : self::STYLE_HEADER_LEFT,
            ];
        }
        $out = [['height' => 22, 'cells' => $headerCells]];

        $groups = [];
        if ($groupBy !== 'none') {
            foreach ($data['rows'] as $row) {
                $gKey = trim((string) ($row[$groupBy] ?? '')) ?: 'Unspecified';
                $groups[$gKey][] = $row;
            }
        } else {
            $groups['__all__'] = $data['rows'];
        }

        $rowIndex = 0;
        foreach ($groups as $gLabel => $groupRows) {
            if ($groupBy !== 'none') {
                $count = count($groupRows);
                $suffix = $count === 1 ? '1 dealer' : "{$count} dealers";
                $out[] = $this->bannerRow("{$gLabel} ({$suffix})", self::STYLE_GROUP, 20, $colCount);
            }

            foreach ($groupRows as $row) {
                $alt = $rowIndex % 2 === 1;
                $cells = [];
                foreach ($cols as $col) {
                    $val = $row[$col] ?? null;
                    if ($col === 'monthlyRent') {
                        $style = is_numeric($val)
                            ? ($alt ? self::STYLE_BODY_CURRENCY_ALT : self::STYLE_BODY_CURRENCY)
                            : ($alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT);
                        $cells[] = ['value' => is_numeric($val) ? (float) $val : '—', 'style' => $style];
                    } elseif ($col === 'remainingValidityDays') {
                        $style = is_numeric($val)
                            ? ($alt ? self::STYLE_BODY_INT_ALT : self::STYLE_BODY_INT)
                            : ($alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT);
                        $cells[] = ['value' => is_numeric($val) ? (int) $val : '—', 'style' => $style];
                    } else {
                        $cells[] = ['value' => $val, 'style' => $alt ? self::STYLE_BODY_LEFT_ALT : self::STYLE_BODY_LEFT];
                    }
                }
                $out[] = ['height' => 19, 'cells' => $cells];
                $rowIndex++;
            }

            if ($showTotals && $groupBy !== 'none') {
                $subRent = $this->deduplicatedRentSum($groupRows);
                $subCells = [];
                foreach ($cols as $cIdx => $col) {
                    if ($cIdx === 0) {
                        $subCells[] = ['value' => "Subtotal · {$gLabel}", 'style' => self::STYLE_TOTAL_LEFT];
                    } elseif ($col === 'monthlyRent') {
                        $subCells[] = ['value' => $subRent ?? '—', 'style' => $subRent !== null ? self::STYLE_TOTAL_CURRENCY : self::STYLE_TOTAL_LEFT];
                    } else {
                        $subCells[] = ['value' => '', 'style' => self::STYLE_TOTAL_LEFT];
                    }
                }
                $out[] = ['height' => 20, 'cells' => $subCells];
            }
        }

        if ($showTotals) {
            $grandCells = [];
            foreach ($cols as $cIdx => $col) {
                if ($cIdx === 0) {
                    $grandCells[] = ['value' => "Grand Total ({$data['totals']['rowCount']})", 'style' => self::STYLE_TOTAL_LEFT];
                } elseif ($col === 'monthlyRent') {
                    $val = $data['totals']['totalMonthlyRent'];
                    $grandCells[] = ['value' => $val ?? '—', 'style' => $val !== null ? self::STYLE_TOTAL_CURRENCY : self::STYLE_TOTAL_LEFT];
                } else {
                    $grandCells[] = ['value' => '', 'style' => self::STYLE_TOTAL_LEFT];
                }
            }
            $out[] = ['height' => 22, 'cells' => $grandCells];
        }

        return ['rows' => $out, 'colCount' => max(1, $colCount)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function deduplicatedRentSum(array $rows): ?float
    {
        $seen = [];
        $sum = 0.0;
        $hasRent = false;

        foreach ($rows as $row) {
            $rent = $row['monthlyRent'] ?? null;
            if (! is_numeric($rent)) {
                continue;
            }
            $leaseId = $row['leaseId'] ?? null;
            if ($leaseId !== null) {
                if (isset($seen[$leaseId])) {
                    continue;
                }
                $seen[$leaseId] = true;
            }
            $sum += (float) $rent;
            $hasRent = true;
        }

        return $hasRent ? round($sum, 2) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function bannerRow(string $text, int $style, float $height, int $mergeCols = 1): array
    {
        $cells = [['value' => $text, 'style' => $style]];
        for ($i = 1; $i < $mergeCols; $i++) {
            $cells[] = ['value' => '', 'style' => $style];
        }

        return [
            'height' => $height,
            'mergeCols' => $mergeCols > 1 ? $mergeCols : 0,
            'cells' => $cells,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kvRow(string $label, mixed $value, int $labelStyle, int $valueStyle, float $height = 19, int $mergeCols = 0): array
    {
        if ($mergeCols > 1) {
            return $this->bannerRow($label, $labelStyle, $height, $mergeCols);
        }

        return [
            'height' => $height,
            'cells' => [
                ['value' => $label, 'style' => $labelStyle],
                ['value' => $value, 'style' => $valueStyle],
                ['value' => '', 'style' => self::STYLE_DEFAULT],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function spacerRow(): array
    {
        return ['height' => 10, 'cells' => []];
    }

    /**
     * @param  list<array{name: string, spec: array{rows: list<array<string, mixed>>, freezeRow: int}}>  $sheets
     */
    private function packageWorkbook(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'dnd-report-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Unable to create temporary XLSX file.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open temporary XLSX archive.');
            }

            $overrides = '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
            $sheetNodes = '';
            $relsNodes = '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

            foreach ($sheets as $idx => $sheet) {
                $num = $idx + 1;
                $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$num}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
                $escapedName = htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheetNodes .= "<sheet name=\"{$escapedName}\" sheetId=\"{$num}\" r:id=\"rId{$num}\"/>";
                $relsNodes .= "<Relationship Id=\"rId{$num}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$num}.xml\"/>";

                if (! $zip->addFromString("xl/worksheets/sheet{$num}.xml", $this->worksheetXml($sheet['spec']))) {
                    throw new RuntimeException("Unable to write worksheet {$num}.");
                }
            }

            $parts = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                    .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                    .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                    .$overrides
                    .'</Types>',
                '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                    .'</Relationships>',
                'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                    ."<sheets>{$sheetNodes}</sheets>"
                    .'</workbook>',
                'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .$relsNodes
                    .'</Relationships>',
                'xl/styles.xml' => $this->stylesXml(),
            ];

            foreach ($parts as $name => $xml) {
                if (! $zip->addFromString($name, $xml)) {
                    throw new RuntimeException("Unable to write XLSX part {$name}.");
                }
            }

            if (! $zip->close() || ($contents = file_get_contents($path)) === false) {
                throw new RuntimeException('Unable to finalize XLSX workbook.');
            }

            return $contents;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, freezeRow: int}  $spec
     */
    private function worksheetXml(array $spec): string
    {
        $rows = $spec['rows'];
        $freezeRow = (int) ($spec['freezeRow'] ?? 0);

        // Compute clean auto column widths (excluding merged banner rows)
        $colWidths = [];
        foreach ($rows as $row) {
            if (($row['mergeCols'] ?? 0) > 1) {
                continue;
            }
            foreach ($row['cells'] as $cIdx => $cell) {
                $val = $cell['value'];
                $len = is_numeric($val) ? strlen(number_format((float) $val, 2)) + 3 : mb_strlen((string) ($val ?? ''));
                $colWidths[$cIdx] = max($colWidths[$cIdx] ?? 12, min(42, $len + 4));
            }
        }

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        // Sheet views (gridlines + optional freeze pane)
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->writeAttribute('showGridLines', '1');
        if ($freezeRow > 0) {
            $xml->startElement('pane');
            $xml->writeAttribute('ySplit', (string) $freezeRow);
            $xml->writeAttribute('topLeftCell', 'A'.($freezeRow + 1));
            $xml->writeAttribute('activePane', 'bottomLeft');
            $xml->writeAttribute('state', 'frozen');
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();

        // Column widths
        if ($colWidths !== []) {
            $xml->startElement('cols');
            foreach ($colWidths as $cIdx => $width) {
                $colNum = $cIdx + 1;
                $xml->startElement('col');
                $xml->writeAttribute('min', (string) $colNum);
                $xml->writeAttribute('max', (string) $colNum);
                $xml->writeAttribute('width', (string) $width);
                $xml->writeAttribute('customWidth', '1');
                $xml->endElement();
            }
            $xml->endElement();
        }

        $merges = [];
        $xml->startElement('sheetData');

        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $rowNum);
            if (! empty($row['height'])) {
                $xml->writeAttribute('ht', (string) $row['height']);
                $xml->writeAttribute('customHeight', '1');
            }

            if (($row['mergeCols'] ?? 0) > 1) {
                $endCol = $this->columnLetter((int) $row['mergeCols']);
                $merges[] = "A{$rowNum}:{$endCol}{$rowNum}";
            }

            foreach ($row['cells'] as $cIdx => $cell) {
                $ref = $this->columnLetter($cIdx + 1).$rowNum;
                $value = $cell['value'];
                $style = (int) ($cell['style'] ?? self::STYLE_DEFAULT);

                $xml->startElement('c');
                $xml->writeAttribute('r', $ref);
                if ($style > 0) {
                    $xml->writeAttribute('s', (string) $style);
                }

                if (is_int($value) || is_float($value)) {
                    $xml->writeAttribute('t', 'n');
                    $xml->writeElement('v', (string) $value);
                } elseif (is_bool($value)) {
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->writeElement('t', $value ? 'Yes' : 'No');
                    $xml->endElement();
                } else {
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->writeElement('t', $this->sanitizeCellString($value === null ? '' : (string) $value));
                    $xml->endElement();
                }
                $xml->endElement();
            }
            $xml->endElement();
        }

        $xml->endElement(); // sheetData

        if ($merges !== []) {
            $xml->startElement('mergeCells');
            $xml->writeAttribute('count', (string) count($merges));
            foreach ($merges as $ref) {
                $xml->startElement('mergeCell');
                $xml->writeAttribute('ref', $ref);
                $xml->endElement();
            }
            $xml->endElement();
        }

        $xml->endElement(); // worksheet
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function stylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="2">
    <numFmt numFmtId="164" formatCode="&quot;₱&quot;#,##0.00"/>
    <numFmt numFmtId="165" formatCode="#,##0"/>
  </numFmts>
  <fonts count="6">
    <font><sz val="10"/><color rgb="FF1D2B41"/><name val="Calibri"/></font>
    <font><b/><sz val="13"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><i/><sz val="9.5"/><color rgb="FF526482"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FF0B2447"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FF0B2447"/><name val="Calibri"/></font>
  </fonts>
  <fills count="7">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF0B2447"/><bgColor indexed="64"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFE8F0FE"/><bgColor indexed="64"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFEEF2F7"/><bgColor indexed="64"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>
  </fills>
  <borders count="5">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFDCE6F2"/></left>
      <right style="thin"><color rgb="FFDCE6F2"/></right>
      <top style="thin"><color rgb="FFDCE6F2"/></top>
      <bottom style="thin"><color rgb="FFDCE6F2"/></bottom>
      <diagonal/>
    </border>
    <border>
      <left style="thin"><color rgb="FF0B2447"/></left>
      <right style="thin"><color rgb="FF0B2447"/></right>
      <top style="thin"><color rgb="FF0B2447"/></top>
      <bottom style="medium"><color rgb="FFB42338"/></bottom>
      <diagonal/>
    </border>
    <border>
      <left style="thin"><color rgb="FFDCE6F2"/></left>
      <right style="thin"><color rgb="FFDCE6F2"/></right>
      <top style="thin"><color rgb="FF0B2447"/></top>
      <bottom style="double"><color rgb="FF0B2447"/></bottom>
      <diagonal/>
    </border>
    <border>
      <left/><right/><top/>
      <bottom style="medium"><color rgb="FFB42338"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="17">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="165" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="4" fillId="5" borderId="3" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="165" fontId="4" fillId="5" borderId="3" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="164" fontId="4" fillId="5" borderId="3" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="0" fontId="5" fillId="6" borderId="4" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="4" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
  </cellXfs>
</styleSheet>
XML;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    private function sanitizeCellString(string $value): string
    {
        $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';

        if ($clean !== '' && in_array($clean[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $clean = "'".$clean;
        }

        return $clean;
    }

    /**
     * @param  array<string, true>  $usedNames
     */
    private function uniqueSheetName(string $raw, array &$usedNames): string
    {
        $clean = preg_replace('/[\\\\\\/?*\\[\\]:]/', '', $raw) ?? 'Sheet';
        $clean = trim($clean) ?: 'Sheet';
        $base = mb_substr($clean, 0, 31);

        if (! isset($usedNames[$base])) {
            $usedNames[$base] = true;

            return $base;
        }

        $counter = 2;
        while (true) {
            $suffix = " ({$counter})";
            $candidate = mb_substr($clean, 0, 31 - mb_strlen($suffix)).$suffix;
            if (! isset($usedNames[$candidate])) {
                $usedNames[$candidate] = true;

                return $candidate;
            }
            $counter++;
        }
    }
}
